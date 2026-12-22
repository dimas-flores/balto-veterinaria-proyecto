/** Refresh Commerce's authoritative totals before allowing checkout. */
(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.baltoCartUpdate = {
    attach(context) {
      once('balto-cart-update', '.balto-cart-form', context).forEach((form) => {
        const update = form.querySelector('[data-drupal-selector="edit-submit"]');
        const checkout = form.querySelector('[data-drupal-selector="edit-checkout"]');
        const quantities = [...form.querySelectorAll('.quantity-edit-input')];
        if (!update || !checkout || !quantities.length) return;
        let dirty = false, busy = false, lastEditedName = '';
        const status = document.createElement('p');
        status.className = 'cart-update-status';
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        form.querySelector('.form-actions').before(status);
        form.classList.add('cart-auto-update');
        const markDirty = (name) => {
          lastEditedName = name || lastEditedName;
          dirty = true;
          form.classList.add('cart-totals-pending');
          checkout.disabled = true;
          status.textContent = 'Cantidad modificada. Actualizaremos el total al salir del campo.';
        };
        const save = async () => {
          if (busy || !dirty) return;
          if (!form.reportValidity()) return;
          busy = true;
          const focusedName = (form.contains(document.activeElement) ? document.activeElement.name : '') || lastEditedName;
          // Capture successful controls before disabling them.
          const data = new FormData(form, update);
          form.setAttribute('aria-busy', 'true');
          quantities.forEach(input => { input.readOnly = true; });
          form.querySelectorAll('[type="submit"]').forEach(button => { button.disabled = true; });
          status.textContent = 'Actualizando cantidades y total…';
          try {
            const response = await fetch(form.action, {method: 'POST', body: data, credentials: 'same-origin'});
            if (!response.ok) throw new Error('update');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const error = page.querySelector('.messages--error');
            if (error) {
              const validationError = new Error(error.textContent.replace(/\s+/g, ' ').trim());
              validationError.customerMessage = true;
              throw validationError;
            }
            const replacement = page.querySelector('form.balto-cart-form');
            if (!replacement) {
              // Removing the final item (quantity 0) uses the existing empty page.
              if (!page.querySelector('.cart-empty-page')) throw new Error('update');
              window.location.assign('/cart');
              return;
            }
            // Drupal's once attributes belong to the old document, not this one.
            replacement.removeAttribute('data-once');
            replacement.querySelectorAll('[data-once]').forEach(el => el.removeAttribute('data-once'));
            const restoreFocus = form.contains(document.activeElement) || document.activeElement === document.body;
            form.replaceWith(replacement);
            Drupal.attachBehaviors(replacement.parentElement);
            replacement.querySelector('.cart-update-status').textContent = 'Carrito actualizado. El total corresponde a estas cantidades.';
            if (restoreFocus && focusedName) replacement.elements.namedItem(focusedName)?.focus({preventScroll: true});
            const badge = page.querySelector('.header-actions .cart-link');
            const current = document.querySelector('.header-actions .cart-link');
            if (badge && current) current.innerHTML = badge.innerHTML;
          }
          catch (error) {
            status.textContent = error.customerMessage ? error.message
              : 'No pudimos confirmar la actualización. Pulsa «Actualizar carrito» para revisar el total antes de continuar.';
            form.classList.add('cart-update-failed');
            form.setAttribute('aria-busy', 'false');
            quantities.forEach(input => { input.readOnly = false; });
            form.querySelectorAll('[type="submit"]').forEach(button => { button.disabled = button === checkout; });
            // An uncertain POST is never replayed automatically.
          }
          finally { busy = false; }
        };
        quantities.forEach(input => {
          input.addEventListener('input', () => markDirty(input.name));
          input.addEventListener('change', () => { markDirty(input.name); save(); });
        });
        form.addEventListener('submit', (event) => {
          if (busy) { event.preventDefault(); return; }
          if (dirty && (event.submitter === update || event.submitter === checkout || !event.submitter)) {
            event.preventDefault();
            save();
          }
        });
      });
    },
  };
})(Drupal, once);
