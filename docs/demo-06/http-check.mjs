import http from 'node:http';
import {readFile,writeFile} from 'node:fs/promises';
const root='E:/laragon/www/salon-demo-202612',origin='http://127.0.0.1:8092';
const access=JSON.parse(await readFile(root+'/storage/app/private/demo06-access.json','utf8'));
const jar=new Map();const results=[];
function request(path,method='GET',body='',headers={}){
 return new Promise((resolve,reject)=>{
  const url=new URL(path,origin);if(url.origin!==origin)return reject(Error('External destination forbidden'));
  const req=http.request(url,{method,headers:{...headers,Cookie:[...jar].map(([k,v])=>k+'='+v).join('; '),...(body?{'Content-Length':Buffer.byteLength(body)}:{})}},res=>{
   for(const cookie of res.headers['set-cookie']||[]){const first=cookie.split(';')[0],i=first.indexOf('=');jar.set(first.slice(0,i),first.slice(i+1));}
   let text='';res.setEncoding('utf8');res.on('data',chunk=>text+=chunk);res.on('end',()=>resolve({status:res.statusCode,headers:res.headers,body:text}));
  });req.setTimeout(20000,()=>req.destroy(Error('HTTP timeout')));req.on('error',reject);if(body)req.write(body);req.end();
 });
}
async function page(path){let result=await request(path);const redirects=[];while([301,302,303,307,308].includes(result.status)&&result.headers.location&&redirects.length<4){redirects.push(result.headers.location);result=await request(result.headers.location);}results.push({path,status:result.status,redirects});return result;}
let ready=false;for(let i=0;i<20;i++){try{const r=await request('/login');if(r.status===200){ready=true;break;}}catch{}await new Promise(r=>setTimeout(r,500));}
if(!ready)throw Error('Demo login server not ready');
const login=await page('/login');const csrf=login.body.match(/name="_token"\s+value="([^"]+)"/)?.[1];if(!csrf)throw Error('CSRF form token missing');
const body=new URLSearchParams({_token:csrf,email:access.email,password:access.password}).toString();
const signed=await request('/login','POST',body,{'Content-Type':'application/x-www-form-urlencoded','Origin':origin,'Referer':origin+'/login'});
if(signed.status!==302||signed.headers.location?.endsWith('/login'))throw Error('Real login failed; HTTP '+signed.status);
results.push({path:'POST /login',status:signed.status,authenticated_redirect:signed.headers.location});
const dashboard=await page('/');if(dashboard.status!==200||!dashboard.body.includes('Propietario Demo Academica'))throw Error('Authenticated Dashboard failed');
const api=await request('/panel/api/datos?rango=hoy','GET','',{Accept:'application/json'});let apiJson=false;try{JSON.parse(api.body);apiJson=true;}catch{}
results.push({path:'/panel/api/datos?rango=hoy',status:api.status,json:apiJson});
const assets=[...dashboard.body.matchAll(/(?:src|href)="([^"\s]*\/build\/[^"\s]+)"/g)].map(m=>m[1]);
for(const asset of [...new Set(assets)].slice(0,5)){const r=await request(asset);results.push({path:new URL(asset,origin).pathname,status:r.status});}
for(const path of ['/inventario','/inventario/kardex','/servicios','/agenda','/caja/arqueo','/pos','/historial-ventas','/contabilidad','/contabilidad/mayor','/contabilidad/resultados','/bancos','/rrhh','/empleados','/asistencia','/clientes','/proveedores','/reportes'])await page(path);
const result={url:origin,login:'PASS',dashboard:'PASS',dashboard_api:api.status===200&&apiJson?'PASS':'FAIL',checks:results,HTTP_500:results.filter(r=>r.status>=500),scope:'Real HTTP, session cookies and CSRF. No mocked authentication; no financial POSTs; does not execute browser JavaScript.'};
await writeFile(root+'/storage/app/private/demo06-http-check.json',JSON.stringify(result,null,2));console.log(JSON.stringify(result,null,2));
