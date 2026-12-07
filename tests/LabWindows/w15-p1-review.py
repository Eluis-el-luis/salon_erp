"""Read-only P0/profile/source review; writes only new P1 evidence in repository."""
import hashlib,json,pathlib,subprocess,tarfile
ROOT=pathlib.Path(__file__).resolve().parents[2];OUT=ROOT/'docs/lab-w15-p1'
def h(p):return hashlib.sha256(p.read_bytes()).hexdigest()
def put(n,x):(OUT/n).write_text(json.dumps(x,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
profile=ROOT/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json'
m=json.loads(profile.read_text());expected='7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91'
assert h(profile)==expected
checks={k:h(ROOT/'docs/lab-w15-p0'/k)==v for k,v in m['evidence_sha256'].items()}
assert all(checks.values())
identity=json.loads((ROOT/'docs/lab-w15-p0/guest-final/final-identity.json').read_text())
for k in ['version','uuid','port','datadir','socket','bind_address','sql_mode','engine','account','roles']:assert m['mysql'][k]==identity['identity'][k]
assert m['grants']==identity['grants']
assert m['state']=='PENDING_OWNER_HASH_APPROVAL' and m['approved_hash'] is None and not m['business_authorized']
vbox=pathlib.Path(r'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe')
assert h(vbox)==m['vm']['VBox_sha256']
for path in [pathlib.Path(r'E:\salon-lab-w15'),pathlib.Path(r'E:\salon-lab-w15\vm'),pathlib.Path(r'E:\salon-lab-w15\vm\salon-demo-w15-p0')]:
    assert not path.is_symlink() and not path.is_junction()
vm=subprocess.run([r'C:\Program Files\Oracle\VirtualBox\VBoxManage.exe','showvminfo','salon-demo-w15-p0','--machinereadable'],capture_output=True,text=True,check=True).stdout
assert 'VMState="poweroff"' in vm and 'UUID="'+m['vm']['uuid']+'"' in vm
assert '"W15-SATA-ImageUUID-0-0"="'+m['vm']['disk_uuid']+'"' in vm
assert 'memory='+str(m['vm']['RAM_MiB']) in vm and 'cpus='+str(m['vm']['vCPUs']) in vm
assert all('nic'+str(i)+'="none"' in vm for i in range(1,9))
assert 'uart1="off"' in vm and 'SharedFolderName' not in vm and 'Forwarding(' not in vm
(OUT/'vm-observed.txt').write_text(vm,encoding='utf-8')
bundle=pathlib.Path(r'E:\salon-lab-w15\media\w15-sources.tar.gz')
assert h(bundle)=='e4b175af87a0098c14802ef7e349878d5807446ecf64184e0aa2a8b1cb02db81'
with tarfile.open(bundle,'r:gz') as t:
    raw=t.extractfile('w15-source-manifest.json').read()
    assert hashlib.sha256(raw).hexdigest()==m['source_manifest_sha256']
    source=json.loads(raw)
    bad=[]
    for name,digest in source['files'].items():
        if hashlib.sha256(t.extractfile(name).read()).hexdigest()!=digest:bad.append(name)
    assert not bad
names=source['files'];app=sorted(n for n in names if n.startswith('app/'))
local_app_matches={n:(ROOT/n).is_file() and h(ROOT/n)==names[n] for n in app}
assert all(local_app_matches.values())
required=['app/Http/Controllers/'+n+'.php' for n in ['InventarioController','VentaController','CajaController']]
required+=['app/Services/'+n+'.php' for n in ['CompraService','InventarioService','UnitInventoryService','StockLedger','ContabilidadService','LibroPagosService','CashRefundService','CashRefundFunds','CashRefundGate','CashDemoBoundary','CarritoVentaService','NotificationService'] if n!='StockLedger']
required+=['app/Models/'+n+'.php' for n in ['StockLedger','Usuario','Articulo','Venta','DetalleVenta','Pago','SesionCaja','Lote','FacturaCompra','CuentaPorPagar','CashRefund']]
required+=['tests/LabWindows/bootstrap-w13-r2.php','tests/LabWindows/bootstrap-w14.php','vendor/autoload.php']
required=[n for n in required if (ROOT/n).is_file() or n=='vendor/autoload.php']
missing=[{'path':n,'sha256':h(ROOT/n) if (ROOT/n).is_file() else None,'state':'MISSING_IN_TRANSFER','purpose':'Requires allowlisted transfer/adaptation after separate approval; historical bootstrap cannot run unchanged'} for n in required if n not in names]
put('code-review.json',{'bundle_sha256':h(bundle),'manifest_sha256':hashlib.sha256(raw).hexdigest(),'verified_files':len(names),'packages':source['runtime_packages'],'application_files_transferred':app,'local_app_hash_matches':local_app_matches,'autoload_ready':False,'missing_representative_entry_dependencies':missing,'warning':'P0 source bundle is deliberately partial. Full transitive code/contract/launcher closure is not yet an accredited commercial package. No download, extraction to VM, autoload generation or bootstrap performed.'})
put('profile-review.json',{'profile_sha256':h(profile),'expected_hash_matches':True,'p0_evidence_hashes':checks,'p0_identity_matches':True,'vm_state_now':'poweroff','network_adapters_now':0,'fresh_sql_queries':0,'fresh_guest_binary_hashes':False,'identity_sql_source':'Preserved P0 signed-by-hash evidence, not a fresh SQL session. Must repeat at installation preflight.','owner_approval':False,'promotion':'BLOCKED','blockers':['Owner approval of observed hash absent','TargetProfile consumes a different SEALED schema and hardcodes 8.4.3; observed actual 8.4.13 is not promoted','Future ERP/runtime grants and launcher/code/closed-query hashes not yet accredited'],'isolation':'Current VBox configuration + preserved P0 namespace/process/ACL evidence; no claim of continuous guest observation while powered off'})
print(json.dumps({'profile_hash':h(profile),'evidence_hashes':len(checks),'source_files':len(names),'app_files':len(app),'missing_representative_files':len(missing),'vm':'poweroff'}))
