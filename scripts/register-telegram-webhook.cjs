// Token del entorno de n8n y secreto por stdin: nunca se imprimen ni van en argv.
const fs = require('node:fs');
async function main() {
 const token = process.env.TELEGRAM_BOT_TOKEN;
 const secret = fs.readFileSync(0,'utf8').trim();
 const target = process.argv[2];
 if (!token || !/^[a-f0-9]{64}$/.test(secret) || !/^https:\/\/(balto\.mijaelflores\.dev|baltovet\.mooo\.com)\/webhook\/balto-bot-webhook\/webhook$/.test(target||'')) throw new Error('Configuración inválida');
 const api = async (method, body) => {
  const r=await fetch(`https://api.telegram.org/bot${token}/${method}`, {method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body),signal:AbortSignal.timeout(20000)});
  const data=await r.json();
  if(!r.ok || data.ok!==true) throw new Error('Telegram no aceptó la operación');
  return data.result;
 };
 await api('setWebhook',{url:target,secret_token:secret,allowed_updates:['message','callback_query'],drop_pending_updates:false});
 const info=await api('getWebhookInfo',{});
 if(info.url!==target)throw new Error('La URL registrada no coincide');
 console.log(JSON.stringify({url:info.url,pending_updates:info.pending_update_count,allowed_updates:info.allowed_updates}));
}
main().catch(()=>{console.error('No se pudo registrar o verificar el webhook. Las claves no se mostraron.');process.exit(1);});
