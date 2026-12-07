"""Offline privilege/dependency matrices. Does not issue GRANT or SQL."""
import hashlib,json,pathlib,re
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/lab-w15-p1'
def load(p):return json.loads((R/p).read_text(encoding='utf-8'))
def save(n,x):(D/n).write_text(json.dumps(x,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
manifest=load('docs/lab-w15-p1/ddl-manifest.json');schema=load('docs/lab-w15-p1/expected-schema.json')
writer={
 'cash_demo_runs':('SIU','Control PREPARE/claim/CAS/result; generation, never arbitrary reset'),
 'cash_demo_operations':('SIU','Journal and exact postconditions before outer commit'),
 'cash_sessions':('SIU','New attributed session, OPEN/CLOSE/evidence only'),
 'sales':('SIU','New marked sale and its status/evidence'),
 'sale_details':('SI','New details only; original shared read'),
 'pagos':('SIU','INSERT payment/change; UPDATE granted for FOR UPDATE only, original immutable'),
 'items':('SU','Quantity/average/updated_at of documented item only'),
 'lotes':('SU','Original lot quantity/updated_at only, no acquisition cost change'),
 'stock_ledger_entries':('SIU','INSERT new output/return; U only for row locks, no history rewrite'),
 'stock_unit_movements':('SIU','INSERT sources/inverses; U only for row locks'),
 'stock_unit_lot_allocations':('SIU','INSERT allocations/inverses; U only for row locks'),
 'asientos_contables':('SIU','INSERT ING/CMV/REV, U for locking originals only'),
 'detalle_asientos':('SIU','INSERT exact accounting vectors, U for locking only'),
 'comisiones_generadas':('SU','Paid guard and pending cancellation; no new commission in selected product flow'),
 'cash_refunds':('SIU','prepared to recorded, exact authorized receipt'),
 'cash_refund_payments':('SI','Links to preserved payments'),
 'users':('SU','Identity/PIN/open mutex; U for locks only, not role or secret changes'),
 'cuentas_contables':('S','Shared account catalogue resolution'),
 'monedas':('S','NIO shared resolution'),
 'periodos_contables':('SI','Open period lookup/autogeneration, no closing')}
expand=lambda letters:[{'S':'SELECT','I':'INSERT','U':'UPDATE'}[c] for c in letters]
prep={k:expand(v[0]) for k,v in writer.items()}
for k in ['roles','users','providers','items','monedas','cuentas_contables']:prep[k]=sorted(set(prep.get(k,[])+['SELECT','INSERT']))
for k in ['purchase_invoices','purchase_invoice_lines','stock_ledger_entries','lotes','cuentas_por_pagar']:prep[k]=sorted(set(prep.get(k,[])+['SELECT','INSERT','UPDATE']))
prep['providers']=sorted(set(prep['providers']+['UPDATE'])) # locking and credit terms, not policy edit
for k in prep:assert k in schema
save('privilege-matrix.json',{
 'status':'PROPOSAL_NOT_APPLIED','current_grants':manifest['target']['grants'],
 'accounts':{'administrator':'Trusted maintenance only; unlock provisioner and exact temporary GRANT/REVOKE; not functional runner','structural':'w15_structural@127.0.0.1 remains LOCKED in P1; CREATE on approved schema already recorded. Temporary table privileges below require separate approval and restoration. No global grants.','writer':'w15_writer@127.0.0.1 currently technical probe only; future preparation and armed profiles are distinct grant sets, verified before arming','observer':'w15_observer@127.0.0.1 currently technical probe SELECT only; future SELECT exactly on reviewed plan tables, no DML/DDL/lock privilege'},
 'ddl':[{'position':s['position'],'phase':s['phase'],'sql':s['sql'],'sha256':s['sql_sha256'],'verb':s['verb'],'target':s['table'],'target_required':s['privileges_on_target'],'already_existing_schema_privileges':['CREATE'],'temporary_required_on_target':[p for p in s['privileges_on_target'] if p!='CREATE'],'references_on_existing_parents':s['references_privileges'],'grant_when':s['grant_timing'],'revoke':'Finally on success or exception; compare exact original user/host/object/privilege/roles sets; stop after partial DDL, never destructive compensation'} for s in manifest['statements']],
 'armed_writer':[{'table':t,'privileges':expand(v[0]),'functional_contract':v[1]} for t,v in writer.items()],
 'preparatory_writer_outside_armed':prep,
 'structural_parents_no_armed_dml':sorted(set(schema)-set(writer)),
 'denied_writer':['DELETE','CREATE','ALTER','DROP','INDEX','REFERENCES','FILE','EXECUTE','PROCESS','GRANT OPTION','roles'],
 'locks':'FOR UPDATE: SELECT + UPDATE selected, not DELETE/LOCK TABLES. FOR SHARE: SELECT. U is actual SQL capability and must be denied functionally where lock-only. Grants do not prevent arbitrary SQL with an authorized writer credential.',
 'proof_pending':'No grants issued or operational matrix tested on new ERP objects; compare exact SHOW GRANTS/roles after each grant and final restoration. Never grant object permissions on a nonexistent table.'})
lock=load('composer.lock');mods=(R/'docs/lab-w15-p0/guest-final/infrastructure/php-modules.txt').read_text(encoding='utf-8').lower().splitlines()
required=sorted({k[4:].lower() for p in lock['packages'] for k in p.get('require',{}) if k.startswith('ext-')})
missing=sorted(set(required)-set(mods))
framework=next(p for p in lock['packages'] if p['name']=='laravel/framework')
save('php-platform-review.json',{'source':'composer.lock runtime package require vs preserved P0 php -m (default CLI, not future -n launcher)','composer_lock_sha256':hashlib.sha256((R/'composer.lock').read_bytes()).hexdigest(),'php_modules_evidence_sha256':hashlib.sha256((R/'docs/lab-w15-p0/guest-final/infrastructure/php-modules.txt').read_bytes()).hexdigest(),'php_observed_p0':'8.3.37','laravel_locked':framework['version'],'laravel_php_requirement':framework['require']['php'],'runtime_platform_requirements':[{'package':p['name'],'version':p['version'],'requirements':{k:v for k,v in p.get('require',{}).items() if k=='php' or k.startswith('ext-')}} for p in lock['packages']],'required_extensions':required,'missing_in_p0_default_modules':missing,'explicit_launcher_extensions_required':['mysqlnd','pdo','pdo_mysql','mbstring','bcmath','ctype','tokenizer','fileinfo','openssl','session','filter','dom','xml','xmlreader','xmlwriter','simplexml','iconv','zip','zlib','gd (locked spreadsheet dependency)'],'autoload_generated':False,'composer_scripts_forbidden':['setup','post-create-project-cmd','post-root-package-install','post-autoload-dump unless independently reviewed'],'future_autoload':'Prepare allowlisted files and generate autoload offline with --no-scripts --no-plugins after separate approval; never composer setup/artisan/package discovery against enterprise config. Verify platform without installing now.','warning':'P0 fixed probe uses php -n and loads mysqlnd/PDO/pdo_mysql/posix only; global php -m is not evidence for a future Laravel launcher.'})
# Source graph hashes for review, without executing any application class.
seeds=['app/Http/Controllers/'+n+'.php' for n in ['InventarioController','VentaController','CajaController']]
seeds+=['app/Services/'+n+'.php' for n in ['CompraService','UnitInventoryService','CashRefundService','CashRefundFunds','CashDemoBoundary','LibroPagosService','ContabilidadService']]
seeds+=['app/Services/CashDemoDurable/'+p.name for p in (R/'app/Services/CashDemoDurable').glob('*.php')]
seen={};pending=list(seeds)
while pending:
 f=pending.pop()
 if f in seen or not (R/f).is_file():continue
 data=(R/f).read_bytes();seen[f]=hashlib.sha256(data).hexdigest();text=data.decode('utf-8-sig')
 for cls in re.findall(r'(?:\\)?App\\[A-Za-z_\\]+',text):
  path='app/'+cls[4:].replace('\\','/')+'.php'
  if path not in seen:pending.append(path)
save('future-code-source-candidates.json',{'status':'STATIC_CANDIDATE_NOT_COMMERCIAL_ALLOWLIST','sources':dict(sorted(seen.items())),'limits':'Static imports/FQCN only; grouped imports, container resolution, dynamic relations and helper/config bindings require further closure. Contains dormant modules referenced by shared classes; does not authorize their routes/schema. No files copied to VM.','required_non_php':['composer.json','composer.lock','minimal reviewed config/salon.php values','own testing bootstrap without .env','dedicated durable connection/authorities/postcondition reader','signed closed SQL/model contract','fixed systemd launcher and observer policy'],'missing_capabilities':['MySQL 8.4.13 TargetProfile compatibility/owner approval','real segregated Environment and postcondition reader','business SQL/model accreditation','all ERP actors/account fixtures and isolated PIN/rate limiter configuration'],'no_bootstrap_executed':True})
print(json.dumps({'armed_tables':len(writer),'preparatory_tables':len(prep),'ddl_privilege_rows':len(manifest['statements']),'missing_extensions':missing,'static_source_candidates':len(seen)}))
