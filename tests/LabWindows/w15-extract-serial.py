import base64,hashlib,json,pathlib,re
r=pathlib.Path(r'E:\salon-lab-w15')
paths=[r/'private/serial-finish.log']+list((r/'private').glob('serial-post-diagnostic*.log'))
serial='\n'.join(p.read_bytes().decode(errors='replace') for p in paths if p.exists())
matches=re.findall(r'W15\|PUBLIC_EVIDENCE\|(provisioned)\|([A-Za-z0-9+/=]+)',serial)
assert matches,'No complete public attestation yet'
for name,data in matches:
 decoded=base64.b64decode(data,validate=True);assert decoded[:2]==b'\x1f\x8b'
 dest=r/'evidence'/f'{name}-public-evidence.tar.gz'
 if dest.exists():assert dest.read_bytes()==decoded
 else:dest.write_bytes(decoded)
print(json.dumps({'stage':'provisioned','public_archive_sha256':hashlib.sha256(decoded).hexdigest(),'bytes':len(decoded),'private_console_published':False}))
