/** El acceso móvil envía el mismo formulario Commerce, con su cantidad y token. */
(function (Drupal, once) {
  'use strict';
  Drupal.behaviors.baltoMobileBuy = {
    attach(context) {
      once('balto-mobile-buy', '[data-mobile-buy]', context).forEach((trigger) => {
        const lookup = () => {
          const form = document.querySelector('.product-detail-copy .product-cart-form form');
          return { form, submit: form?.querySelector('[type="submit"]'), quantity: form?.querySelector('input[name^="quantity"]') };
        };
        const sync = () => {
          const { form, submit, quantity } = lookup();
          const unavailable = trigger.dataset.productAvailable !== '1';
          const disabled = unavailable || !form || !submit || submit.disabled;
          if (trigger.disabled !== disabled) trigger.disabled = disabled;
          const amount = Number(quantity?.value || 1);
          const label = unavailable ? 'Agotado' : submit?.disabled ? 'Agregando…' : amount > 1 ? `Agregar ${amount} al carrito` : 'Agregar al carrito';
          if (trigger.textContent !== label) trigger.textContent = label;
        };
        trigger.addEventListener('click', () => {
          const { form, submit } = lookup();
          if (!form || !submit || submit.disabled) return;
          if (!form.reportValidity()) { form.scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
          form.requestSubmit(submit);
        });
        document.addEventListener('input', sync);
        document.addEventListener('change', sync);
        const observer = new MutationObserver(sync);
        observer.observe(document.body, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled'] });
        sync();
      });
    },
  };
})(Drupal, once);
