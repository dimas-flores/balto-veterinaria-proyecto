/** Behavioral checks for delayed saves, checkout gating and uncertain POSTs. */
const {chromium} = require(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const fs = require('node:fs');
const assert = require('node:assert/strict');
const script = fs.readFileSync(require('node:path').join(__dirname,'../drupal/web/themes/custom/vet_theme/js/cart-update.js'),'utf8');
const form = (quantity,total) => `<form class="balto-cart-form" action="https://store.test/cart" method="post"><input class="quantity-edit-input" name="edit_quantity[0]" type="number" min="0" step="1" value="${quantity}" required><div data-drupal-selector="order-total-summary"><span class="order-total-line-value">S/ ${total}</span></div><div class="form-actions"><input type="submit" name="op" data-drupal-selector="edit-submit" value="Actualizar carrito"><input type="submit" name="op" data-drupal-selector="edit-checkout" value="Finalizar compra"></div></form>`;
(async()=>{
 const browser=await chromium.launch({executablePath:process.env.BROWSER_PATH || '/usr/bin/brave-browser',headless:true});
 try {
  for(const scenario of ['success','failure']) {
   const page=await browser.newPage();let posts=0,release;
   await page.route('https://store.test/cart',async route=>{
    posts++;
    assert.match(route.request().postData(),/edit_quantity\[0\][\s\S]*?2/);
    await new Promise(resolve=>{release=resolve;});
    if(scenario==='failure')return route.abort('failed');
    return route.fulfill({status:200,contentType:'text/html',body:form(2,'439.80')});
   });
   await page.setContent(form(3,'659.70'));
   await page.evaluate(()=>{
    window.Drupal={behaviors:{},attachBehaviors(context){for(const b of Object.values(this.behaviors))b.attach(context)}};
    window.once=(_id,selector,context)=>[...context.querySelectorAll(selector)].filter(e=>{if(e.dataset.testAttached)return false;e.dataset.testAttached='1';return true});
   });
   await page.addScriptTag({content:script});await page.evaluate(()=>Drupal.attachBehaviors(document));
   await page.locator('.quantity-edit-input').fill('2');
   assert(await page.locator('[data-drupal-selector="edit-checkout"]').isDisabled());
   await page.locator('.quantity-edit-input').press('Tab');
   await page.waitForFunction(()=>document.querySelector('form').getAttribute('aria-busy')==='true');
   assert(await page.locator('.quantity-edit-input').getAttribute('readonly') !== null);
   // Rapid repeated submits during the request must not replay it.
   await page.locator('form').evaluate(f=>f.dispatchEvent(new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:f.querySelector('[data-drupal-selector="edit-checkout"]')})));
   while(!release)await new Promise(r=>setTimeout(r,10));release();
   if(scenario==='success') {
    await page.waitForFunction(()=>document.querySelector('.cart-update-status').textContent.startsWith('Carrito actualizado'));
    assert.match(await page.locator('.order-total-line-value').innerText(),/439.80/);
    assert(await page.locator('[data-drupal-selector="edit-checkout"]').isEnabled());
    assert.equal(await page.evaluate(()=>document.activeElement.name),'edit_quantity[0]','Keyboard focus survives replacement');
   } else {
    await page.waitForSelector('.cart-update-failed');
    assert.match(await page.locator('.cart-update-status').innerText(), /No pudimos confirmar la actualización/);
    assert(await page.locator('[data-drupal-selector="edit-checkout"]').isDisabled());
    assert(await page.locator('[data-drupal-selector="edit-submit"]').isEnabled());
   }
   assert.equal(posts,1);console.log('OK',scenario,'one POST, authoritative total and checkout gate');await page.close();
  }
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1)});
