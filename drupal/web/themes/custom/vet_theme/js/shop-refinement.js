(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.baltoShopRefinement = {
    attach(context) {
      once('balto-cart-remove', '.balto-cart-form', context).forEach(form => {
        form.addEventListener('submit', event => {
          if (event.submitter?.matches('.delete-order-item')) {
            const name = event.submitter.closest('tr')?.querySelector('.views-field-purchased-entity')?.textContent.trim() || 'este producto';
            if (!window.confirm('¿Quieres quitar ' + name + ' del carrito?')) {
              event.preventDefault();
              // A canceled action must not reach Drupal's document-level
              // duplicate-submit guard and block the next real checkout.
              event.stopImmediatePropagation();
            }
          }
        });
      });
      once('balto-product-help', '[data-product-chat]', context).forEach(button => {
        const widget = document.querySelector('.balto-chat');
        const panel = widget?.querySelector('.chat-panel');
        const launcher = widget?.querySelector('.chat-launcher');
        if (!panel || !launcher) return;
        button.hidden = false;
        button.addEventListener('click', () => { if (panel.hidden) launcher.click(); });
        new MutationObserver(() => {
          button.setAttribute('aria-expanded', String(!panel.hidden));
          if (panel.hidden) button.focus({preventScroll: true});
        }).observe(panel, {attributes: true, attributeFilter: ['hidden']});
      });
    },
  };
})(Drupal, once);
