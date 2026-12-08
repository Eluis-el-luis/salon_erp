"""Static full-ERP dependency inventory, never executes migration/seeder/bootstrap/SQL."""
import pathlib,re,json,hashlib
R=pathlib.Path(__file__).resolve().parents[2];D=R/'docs/demo-03'
files=sorted((R/'database/migrations').glob('*.php'));migrations=[];creates=set();fks=[];risks=[]
for p in files:
 s=p.read_text(encoding='utf-8-sig');up=s.split('function down',1)[0]
 tables=re.findall(r"Schema::create\(\s*['\"]([^'\"]+)",up);creates.update(tables)
 refs=re.findall(r"(?:constrained|on)\(\s*['\"]([^'\"]+)['\"]",up);fks.extend({'migration':p.name,'referenced_table':x}for x in refs)
 signals=sorted(set(re.findall(r'Schema::dropIfExists|Schema::drop\b|dropColumn|FOREIGN_KEY_CHECKS|truncate\(|delete\(|[A-Za-z]+Seeder',up)))
 if signals:risks.append({'file':p.name,'up_review_signals':signals})
 migrations.append({'file':p.name,'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'creates':tables,'referenced_tables_explicit':sorted(set(refs)),'up_review_signals':signals})
models=[]
for p in sorted((R/'app/Models').glob('*.php')):
 s=p.read_text(encoding='utf-8-sig');t=re.search(r"(?:protected|public)\s+(?:\??string\s+)?\$table\s*=\s*['\"]([^'\"]+)",s)
 models.append({'file':p.name,'explicit_table':t.group(1)if t else None,'implicit_name_not_invented':t is None})
seeders=[]
for p in sorted((R/'database/seeders').glob('*.php')):
 s=p.read_text(encoding='utf-8-sig');seeders.append({'file':p.name,'sha256':hashlib.sha256(p.read_bytes()).hexdigest(),'literal_password_hash_calls':len(re.findall(r"(?:Hash::make|bcrypt)\(\s*['\"]",s))})
result={'scope':'ALL_TOP_LEVEL_ERP_MIGRATIONS_STATIC_ONLY_NOT_A_FINAL_DDL_INSTALLER','migration_count':len(files),'create_table_names_seen':sorted(creates),'migration_operations':migrations,'explicit_FK_references':fks,'up_review_risks':risks,'models':models,'explicit_model_tables_without_direct_create':[m for m in models if m['explicit_table']and m['explicit_table']not in creates],'seeders':seeders,'base_seed_sequence':['RoleSeeder','ContabilidadBaseSeeder','CuentasComplementariasSeeder','AdminCatalogoSeeder','RrhhBaseSeeder'],'complete_installation_authorized':False,'reason':'Historical drop/recreate, alterations, backfills and seeder calls require final-schema consolidation; not executing historical migrator','laboratory_subfolder_not_a_business_schema':True}
(D/'schema-inventory.json').write_text(json.dumps(result,indent=2,ensure_ascii=False)+'\n',encoding='utf-8')
print(json.dumps({'migrations':len(files),'created_table_names':len(creates),'up_files_needing_review':len(risks),'explicit_models_without_direct_create':result['explicit_model_tables_without_direct_create'],'seeders_with_literal_password_calls':[x['file']for x in seeders if x['literal_password_hash_calls']]}))
