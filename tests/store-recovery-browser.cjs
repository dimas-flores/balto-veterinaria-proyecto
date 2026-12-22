/** Run with an installed playwright-core module; all POSTs are intercepted. */
const { chromium } = require(process.env.PLAYWRIGHT_MODULE || 'playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, '../drupal/web/themes/custom/vet_theme/js/cart-drawer.js'), 'utf8');
const styles = fs.readFileSync(path.join(__dirname, '../drupal/web/themes/custom/vet_theme/css/store-fixes.css'), 'utf8');
const origin = process.env.BALTO_TEST_ORIGIN || 'https://balto.mijaelflores.dev';
const summary = { count: 3, items: [{title:'Producto de prueba',url:'/product/24',quantity:3,unit_price:'S/ 1.00',total:'S/ 3.00',image:''}], subtotal:'S/ 3.00',cart_url:'/cart',checkout_url:'/cart' };
(async () => {
  const browser = await chromium.launch({ executablePath: process.env.BROWSER_PATH || '/usr/bin/chromium', headless: true });
  try {
    for (const scenario of ['summary-failure', 'lost-post-response', 'rejected-post', 'rapid-submit', 'success']) {
      const context = await browser.newContext({viewport:{width:390,height:844},reducedMotion:'reduce'});
      const page = await context.newPage();
      let posts = 0, reads = 0, override = false, quantityKept = false;
      await page.route('**/*', async route => {
        const request = route.request(), url = new URL(request.url());
        if (request.method() === 'POST') {
          posts++;
          quantityKept = /name="quantity\[0\]\[value\]"\r?\n\r?\n3\r?\n/.test(request.postData() || '') || (request.postData() || '').includes('quantity%5B0%5D%5Bvalue%5D=3');
          if (scenario === 'lost-post-response') return route.abort('failed');
          if (scenario === 'rapid-submit') await new Promise(resolve=>setTimeout(resolve,400));
          return route.fulfill({ status: scenario==='rejected-post'?400:200,contentType:'text/html',body:scenario==='rejected-post'?'<div class="messages--error"><ul><li>La cantidad supera las existencias.</li></ul></div>':'<html><body>Respuesta de prueba</body></html>' });
        }
        if (request.resourceType() === 'script') {
          const response = await route.fetch();
          let bundle = await response.text();
          const marker = bundle.indexOf("const SUMMARY_URL='/carrito/resumen'");
          if (marker !== -1) {
            const start = bundle.lastIndexOf('(function(Drupal)', marker);
            const end = bundle.indexOf('})(Drupal);', marker);
            assert(start !== -1 && end > start, 'Find the precise cart module inside the Drupal bundle');
            bundle = bundle.slice(0,start)+source+bundle.slice(end+'})(Drupal);'.length);
            override = true;
          }
          return route.fulfill({response,body:bundle});
        }
        if (url.pathname === '/carrito/resumen') {
          reads++;
          if (scenario==='summary-failure' && reads===1 || scenario==='rejected-post') return route.fulfill({status:503,contentType:'application/json',body:'{}'});
          return route.fulfill({contentType:'application/json',body:JSON.stringify(summary)});
        }
        return route.continue();
      });
      await page.goto(origin+'/product/24',{waitUntil:'domcontentloaded'});
      await page.waitForFunction(()=>window.Drupal?.baltoCartDrawer);
      await page.locator('[data-mobile-buy]').waitFor();
      assert(override,'The local cart script must be used before any simulated submission');
      await page.addStyleTag({content:styles});
      const quantity = page.locator('.product-detail-copy input[name^="quantity"]').first();
      await quantity.fill('3');await quantity.dispatchEvent('change');
      await page.locator('[data-mobile-buy]').click();
      if (scenario==='rapid-submit') await page.locator('.product-detail-copy form').evaluate(f=>f.dispatchEvent(new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:f.querySelector('[type=submit]')})));
      await page.locator('.cart-drawer-panel').waitFor({state:'visible'});
      if (scenario==='summary-failure' || scenario==='lost-post-response' || scenario==='rejected-post') {
        await page.locator('[data-cart-retry]').waitFor();
        const message=await page.locator('[data-cart-status]').innerText();
        if(scenario==='summary-failure') assert.match(message,/se agregó/);
        if(scenario==='lost-post-response') assert.match(message,/No pudimos confirmar/);
        if(scenario==='rejected-post') assert.match(message,/cantidad supera/);
        if(scenario!=='rejected-post') {
          await page.locator('[data-cart-retry]').click();
          await page.locator('.cart-drawer-item').waitFor();
          assert.equal(reads,scenario==='summary-failure'?2:1,'Retry must perform only the safe summary GET');
        }
      } else await page.locator('.cart-drawer-item').waitFor();
      await page.waitForTimeout(250);
      assert.equal(posts,1,'No outcome, including an uncertain response, may replay the POST');
      assert(quantityKept,'The chosen quantity must be submitted unchanged');
      assert(await page.locator('.product-detail-copy [type=submit]').isEnabled(),'The purchase control must recover');
      console.log('OK '+scenario+': exactly one intercepted POST, quantity=3, recoverable controls');
      await context.close();
    }
  } finally { await browser.close(); }
})().catch(e=>{console.error(e.message);process.exit(1)});
