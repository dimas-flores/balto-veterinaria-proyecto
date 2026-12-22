// Simula Telegram: ninguna petición sale a la red.
const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
(async()=>{
 const requests=[],logs=[];
 const secret='a'.repeat(64),token='fixture-private-token';
 const target='https://balto.mijaelflores.dev/webhook/balto-bot-webhook/webhook';
 await vm.runInNewContext(fs.readFileSync('scripts/register-telegram-webhook.cjs','utf8'),{
  require:()=>({readFileSync:()=>secret}),process:{env:{TELEGRAM_BOT_TOKEN:token},argv:['node','file',target],exit:()=>{throw Error('Falló el registro');}},
  console:{log:message=>logs.push(message),error:()=>{}},AbortSignal,
  fetch:async(url,options)=>{
   const body=JSON.parse(options.body);requests.push({url,body});
   return {ok:true,json:async()=>({ok:true,result:requests.length===1?true:{url:target,pending_update_count:0,allowed_updates:['message','callback_query']}})};
  },
 });
 assert.equal(requests.length,2);
 assert(requests[0].url.endsWith('/setWebhook'));
 assert.equal(requests[0].body.url,target);
 assert.equal(requests[0].body.secret_token,secret);
 assert.equal(requests[0].body.drop_pending_updates,false);
 assert.deepEqual(requests[0].body.allowed_updates,['message','callback_query']);
 assert(requests[1].url.endsWith('/getWebhookInfo'));
 assert(!logs.join('').includes(token));assert(!logs.join('').includes(secret));
 console.log('OK: registra y verifica el webhook; conserva actualizaciones pendientes; no imprime claves ni envía mensajes');
})().catch(e=>{console.error(e);process.exitCode=1;});
