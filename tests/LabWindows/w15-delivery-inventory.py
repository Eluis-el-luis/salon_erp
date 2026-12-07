import hashlib,json,pathlib
repo=pathlib.Path(__file__).resolve().parents[2];evidence=repo/'docs/lab-w15-p0'
selected=list((repo/'tests/LabWindows').glob('w15-*'))+[repo/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json',repo/'docs/LAB_W15_P0_APROVISIONAMIENTO_SEGREGADO.md']
selected += [p for p in evidence.rglob('*') if p.is_file() and p.name!='delivery-files.json']
files={p.relative_to(repo).as_posix():hashlib.sha256(p.read_bytes()).hexdigest()for p in sorted(selected)if p.is_file()}
result={'files':files,'count':len(files),'private_material_included':False,'functional_ERP_changes':False,'note':'New P0 sources and allowlisted public evidence only; self inventory is excluded to avoid circular hashes'}
(evidence/'delivery-files.json').write_text(json.dumps(result,indent=2),encoding='utf-8')
print(json.dumps({'delivery_files':len(files),'observed_manifest_sha256':files['tests/LabWindows/f1c-segregated-target.w15-p0.observed.json']}))
