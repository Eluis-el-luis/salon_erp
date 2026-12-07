"""Closed, offline schema plan. No SQL client, connection, VM mutation or installer."""
import copy, hashlib, json, pathlib, re

ROOT = pathlib.Path(__file__).resolve().parents[2]
OUT = ROOT / 'docs/lab-w15-p1'
def sha(data): return hashlib.sha256(data).hexdigest()
def canonical(x): return json.dumps(x, sort_keys=True, separators=(',', ':'), ensure_ascii=False).encode()
def digest(x): return sha(canonical(x))
def save(name, x): (OUT / name).write_text(json.dumps(x, indent=2, ensure_ascii=False)+'\n', encoding='utf-8')

def split(sql):
    """Split only top-level commas; quoted SQL values retain their exact bytes."""
    result=[]; start=depth=0; quote=None; i=0
    while i<len(sql):
        c=sql[i]
        if quote:
            if c=='\\': i+=2; continue
            if c==quote:
                if i+1<len(sql) and sql[i+1]==quote: i+=2; continue
                quote=None
        elif c in "'`\"": quote=c
        elif c=='(': depth+=1
        elif c==')':
            depth-=1
            if depth<0: raise ValueError('Unbalanced SQL')
        elif c==',' and depth==0: result.append(sql[start:i].strip()); start=i+1
        i+=1
    if quote or depth: raise ValueError('Unclosed SQL')
    return result+[sql[start:].strip()]

ID=r'`?([a-z_][a-z_0-9]*)`?'
def columns(text): return [p.strip().strip('`') for p in text.split(',')]
def empty(): return {'columns':{},'column_order':[],'indexes':{},'foreign_keys':{},'checks':{},'engine':'InnoDB','charset':'utf8mb4','collation':'utf8mb4_unicode_ci'}
def add_column(t, definition, modify=False):
    m=re.fullmatch(ID+r'\s+(.+)',definition,re.I|re.S)
    if not m: raise ValueError('Column '+definition)
    name, tail=m.groups(); after=re.search(r'\s+after\s+'+ID+r'$',tail,re.I)
    if after: tail=tail[:after.start()]
    if modify:
        if name not in t['columns']: raise ValueError('Modify missing column')
        t['columns'][name]=tail; return
    if name in t['columns']: raise ValueError('Duplicate column '+name)
    if after:
        if after[1] not in t['columns']: raise ValueError('AFTER missing '+after[1])
        ordered={}
        for k,v in t['columns'].items():
            ordered[k]=v
            if k==after[1]: ordered[name]=tail
        t['columns']=ordered
    else: t['columns'][name]=tail
    t['column_order']=list(t['columns'])
    if 'primary key' in tail.lower(): t['indexes']['PRIMARY']={'unique':True,'columns':[name],'sql':'PRIMARY KEY (`'+name+'`)','inline':True}

def add(t, action):
    if action.lower().startswith('column '): action=action[7:]
    m=re.fullmatch(r'(unique|index)\s+'+ID+r'\s*\((.+)\)',action,re.I|re.S)
    if m:
        kind,name,cols=m.groups()
        if name in t['indexes']: raise ValueError('Duplicate index '+name)
        t['indexes'][name]={'unique':kind.lower()=='unique','columns':columns(cols),'sql':action};return
    m=re.fullmatch(r'constraint\s+'+ID+r'\s+foreign key\s*\(([^)]+)\)\s+references\s+'+ID+r'\s*\(([^)]+)\)(.*)',action,re.I|re.S)
    if m:
        name,child,parent,refs,rules=m.groups()
        if name in t['foreign_keys']: raise ValueError('Duplicate FK')
        t['foreign_keys'][name]={'columns':columns(child),'parent':parent,'references':columns(refs),'delete':(re.search(r'on delete (cascade|set null|restrict|no action)',rules,re.I) or [None,'NO ACTION'])[1].upper(),'update':(re.search(r'on update (cascade|set null|restrict|no action)',rules,re.I) or [None,'NO ACTION'])[1].upper(),'sql':action};return
    m=re.fullmatch(r'constraint\s+'+ID+r'\s+check\s*\((.*)\)',action,re.I|re.S)
    if m:
        name,expr=m.groups()
        if name in t['checks']: raise ValueError('Duplicate CHECK')
        t['checks'][name]={'expression':expr,'enforced':True,'sql':action};return
    add_column(t,action)

def apply(state, sql):
    m=re.fullmatch(r'create table\s+'+ID+r'\s*\((.*)\)(?:\s+.*)?',sql,re.I|re.S)
    if m:
        name,body=m.groups()
        if name in state: raise ValueError('Table already present '+name)
        # Greedy body is safe for this grammar: options contain no parentheses.
        t=empty()
        for part in split(body): add_column(t,part)
        state[name]=t;return name,'create'
    m=re.fullmatch(r'alter table\s+'+ID+r'\s+(.+)',sql,re.I|re.S)
    if not m: raise ValueError('Not a reviewed DDL shape '+sql[:100])
    name,action=m.groups();t=state[name]
    if action.lower().startswith('add '):
        for a in split(action):
            if not a.lower().startswith('add '): raise ValueError('Unknown multi ALTER')
            add(t,a[4:])
        return name,'alter'
    if action.lower().startswith('modify '): add_column(t,re.sub(r'^modify\s+(?:column\s+)?','',action,flags=re.I),True);return name,'fold_modify'
    m=re.fullmatch(r'drop foreign key\s+'+ID,action,re.I)
    if m: del t['foreign_keys'][m[1]];return name,'fold_drop_fk'
    m=re.fullmatch(r'drop\s+'+ID,action,re.I)
    if m:
        del t['columns'][m[1]];t['column_order']=list(t['columns']);return name,'fold_drop_column'
    raise ValueError('Unknown action '+action)

def validate(state, final=False):
    for name,t in state.items():
        assert t['column_order']==list(t['columns']),('Column ordinal order',name)
        for index in t['indexes'].values():
            assert all(c in t['columns'] for c in index['columns']),name
        for fk in t['foreign_keys'].values():
            assert fk['parent'] in state,(name,fk)
            p=state[fk['parent']]
            assert len(fk['columns'])==len(fk['references'])
            assert any(i['unique'] and i['columns']==fk['references'] for i in p['indexes'].values()),('Nonstandard parent key',name,fk)
            for c,r in zip(fk['columns'],fk['references']):
                assert c in t['columns'] and r in p['columns']
                base=lambda d:re.match(r'(bigint|int|tinyint|smallint)( unsigned)?',d,re.I).group().lower()
                assert base(t['columns'][c])==base(p['columns'][r]),('FK type',name,c)
    if final:
        assert all(t['engine']=='InnoDB' for t in state.values())

def index_support(state):
    """Metadata obligations, not a claim about engine-chosen physical indexes."""
    result={}
    for table,t in state.items():
        result[table]=[]
        for name,fk in t['foreign_keys'].items():
            covering=[n for n,i in t['indexes'].items() if i['columns'][:len(fk['columns'])]==fk['columns']]
            result[table].append({'constraint':name,'required_child_left_prefix':fk['columns'],'explicit_covering_indexes':covering,'engine_backing_index_required':not bool(covering),'verification':'SHOW INDEX: exact ordered left prefix, no prefix lengths or expressions; only engine-generated nonunique backing indexes for declared FK may be extra. Do not confuse them with explicit UNIQUE/PK or accept unrelated extra indexes.'})
    return result

def recognize(sql,position,manifest):
    if not 1<=position<=len(manifest['statements']): raise ValueError('Unknown position')
    s=manifest['statements'][position-1]
    if sql!=s['sql'] or sha(sql.encode())!=s['sql_sha256']: raise ValueError('Outside exact manifest')
    return s

def match_prefix(candidate,manifest):
    """Candidate must be independently normalized from metadata, not a marker."""
    state={};matches=[];want=digest(candidate)
    if digest(state)==want:matches.append(0)
    for s in manifest['statements']:
        apply(state,s['sql'])
        if digest(state)==want:matches.append(s['position'])
    if len(matches)!=1:raise ValueError('Not one exact installed prefix')
    return matches[0]

def build():
    declarations=json.loads((OUT/'declarations.json').read_text(encoding='utf-8'))
    assert declarations['driver_count']==0 and declarations['sql_executed']==0
    policy=json.loads((ROOT/'tests/LabWindows/w15-p1-source-policy.json').read_text())
    for f,h in policy['sources'].items(): assert sha((ROOT/f).read_bytes())==h
    base={};provenance={};later=[];folds=[]
    for d in declarations['declarations']:
        if '/2026_12_' in d['source']: later.append(d);continue
        name,kind=apply(base,d['sql']);provenance.setdefault(name,[]).append({k:d[k] for k in ['source','source_sha256','line','declaration_sha256','sql']})
        if kind.startswith('fold'): folds.append(d)
    # Fresh-table consolidation of H13: source method fixes the historical items FK.
    ref='database/migrations/2026_11_13_000001_point_appointments_to_services.php'
    text=(ROOT/ref).read_text(encoding='utf-8')
    assert "$this->changeReference('items', 'appointments_service_id_foreign', 'services', 'appointments_service_id_services_foreign')" in text
    del base['appointments']['foreign_keys']['appointments_service_id_foreign']
    action='constraint `appointments_service_id_services_foreign` foreign key (`service_id`) references `services` (`id`) on delete NO ACTION on update NO ACTION'
    add(base['appointments'],action)
    provenance['appointments'].append({'source':ref,'source_sha256':sha((ROOT/ref).read_bytes()),'transformation':'Final fresh-table FK from reviewed changeReference; no DROP executed','sql':action})
    validate(base,True)
    planned=[]
    for name,t in base.items():
        sql='create table `'+name+'` ('+', '.join('`'+c+'` '+d for c,d in t['columns'].items())+') engine=InnoDB default character set utf8mb4 collate utf8mb4_unicode_ci'
        planned.append({'sql':sql,'phase':'BASE_CREATE','sources':provenance[name]})
    for kind,phase in [('indexes','BASE_INDEX'),('foreign_keys','BASE_FK'),('checks','BASE_CHECK')]:
        for name,t in base.items():
            for obj,v in t[kind].items():
                if v.get('inline'):continue
                planned.append({'sql':'alter table `'+name+'` add '+v['sql'],'phase':phase,'sources':provenance[name]})
    for d in later: planned.append({'sql':d['sql'],'phase':'F1B' if '/2026_12_03_' in d['source'] else 'F1C' if '/2026_12_04_' in d['source'] else 'DURABLE_V2','sources':[{k:d[k] for k in ['source','source_sha256','line','declaration_sha256']}]})
    state={};statements=[]
    for p in planned:
        before=digest(state);sql=p['sql'];target=re.match(r'(?:create|alter) table\s+'+ID,sql,re.I)[1]
        old=copy.deepcopy(state.get(target));name,kind=apply(state,sql)
        assert kind in ['create','alter'] and target==name
        validate(state)
        refs=re.findall(r'\breferences\s+`?([a-z_]+)`?',sql,re.I)
        # MySQL manual: ALTER requires ALTER, CREATE, INSERT. INDEX is retained
        # only for index operations; REFERENCES is scoped to each parent table.
        priv=['CREATE'] if kind=='create' else ['ALTER','CREATE','INSERT']
        if re.search(r'\badd (?:unique|index)\b',sql,re.I):priv+=['INDEX']
        s={'position':len(statements)+1,**p,'sql_sha256':sha(sql.encode()),'verb':'CREATE TABLE' if kind=='create' else 'ALTER TABLE','table':target,'privileges_on_target':priv,'references_privileges':sorted(set(refs)),'grant_timing':'CREATE on approved schema for new table; object ALTER/INDEX/INSERT only after existence; REFERENCES on parents before FK','requires_prefix':len(statements),'prefix_before_sha256':before,'prefix_after_sha256':digest(state),'expected_target_before':old,'expected_target_after':copy.deepcopy(state[target]),'fk_index_obligations_after':index_support(state)[target],'verification':'Fresh provisioner+observer metadata; COLUMNS incl ORDINAL_POSITION/types/defaults/generated AST; STATISTICS incl implicit FK-support indexes; SHOW CREATE; REFERENTIAL_CONSTRAINTS+KEY_COLUMN_USAGE; CHECK_CONSTRAINTS+TABLE_CONSTRAINTS ENFORCED=YES. Compare definitions, not names.'}
        statements.append(s)
    validate(state,True)
    # Base folding must preserve exact final definitions, including column order.
    for name,t in base.items():
        # Later phases legitimately extend some base tables.
        for col,definition in t['columns'].items(): assert state[name]['columns'][col]==definition
    manifest={'format':'LAB-W15-P1-CLOSED-DDL/1','status':'REVIEW_ONLY_NOT_AUTHORIZED','compiler_sources':{p:sha((ROOT/p).read_bytes()) for p in ['tests/LabWindows/w15-p1-compile.php','tests/LabWindows/w15-p1-build.py','tests/LabWindows/w15-p1-source-policy.json','vendor/laravel/framework/src/Illuminate/Database/Schema/Grammars/MySqlGrammar.php']},'target':json.loads((ROOT/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json').read_text()),'observed_profile_sha256':sha((ROOT/'tests/LabWindows/f1c-segregated-target.w15-p0.observed.json').read_bytes()),'profile_approval':False,'sql_executed':0,'initial_state':'Only preserved w15_technical_probe(id,value), row (1,42); no planned table exists. Verify live before installation.','charset_policy':'Explicit utf8mb4_unicode_ci for new base tables; nullable/default/type declarations unchanged; existing technical object excluded','statements':statements,'final_schema_sha256':digest(state),'partial_installation':'Derive exact prefix by replaying this immutable manifest into virtual state; compare normalized metadata for ALL planned tables, not just progress marker. Accept exactly one matching prefix; reject holes, extra objects or incompatible definitions. Append confirmations to a new installation journal; no replay/up()/DROP.','grants_applied':False,'capabilities_enabled':False}
    manifest['logical_sha256']=digest(manifest)
    save('ddl-manifest.json',manifest);save('expected-schema.json',state);save('folded-history-not-executable.json',folds)
    save('fk-index-verification.json',index_support(state))
    save('migration-inventory.json',{'sources':policy['sources'],'additional_source':{ref:sha((ROOT/ref).read_bytes())},'exclusions':declarations['excluded'],'base_consolidation':'Fresh empty target only; historical DROP/MODIFY become final CREATE definitions. Never execute original up()/down().'})
    (OUT/'installation-plan.sql').write_text('-- REVIEW ONLY. No runner/authorization supplied. Preserve technical table.\n'+'\n\n'.join('-- '+str(s['position'])+' '+s['phase']+' '+s['sql_sha256']+'\n'+s['sql']+';' for s in statements)+'\n',encoding='utf-8')
    # Selftests exercise the actual exact recognizer and reducer, no MySQL.
    checks=0
    def yes(v):
        nonlocal checks
        assert v;checks+=1
    def no(fn):
        try:fn()
        except (ValueError,KeyError,AssertionError):yes(True);return
        raise AssertionError('Invalid plan accepted')
    replay={}
    for s in statements:
        yes(recognize(s['sql'],s['position'],manifest) is s)
        yes(digest(replay)==s['prefix_before_sha256']);apply(replay,s['sql']);yes(digest(replay)==s['prefix_after_sha256'])
        no(lambda:recognize(s['sql']+'; DROP TABLE sales',s['position'],manifest))
        no(lambda:recognize(s['sql'].replace(s['table'],'alien_table',1),s['position'],manifest))
        if s['position']>1:no(lambda:recognize(s['sql'],s['position']-1,manifest))
        yes(s['verb']!='ALTER TABLE' or {'ALTER','CREATE','INSERT'}<=set(s['privileges_on_target']))
    for bad in ['DROP TABLE sales','TRUNCATE sales','UPDATE sales SET total=0','CREATE TABLE alien(id int)','ALTER TABLE sales ADD extra INT']:
        no(lambda:recognize(bad,1,manifest))
    yes(digest(replay)==digest(state));yes(len(state)==35)
    yes(sum(s['phase']=='F1B' for s in statements)==25);yes(sum(s['phase']=='F1C' for s in statements)==30)
    # Wrong types, missing referenced unique, holes and double-create must fail.
    broken=copy.deepcopy(state);broken['users']['columns']['id']='int not null';no(lambda:validate(broken))
    broken=copy.deepcopy(state);broken['cash_sessions']['indexes'].pop('demo_session_owner_identity');no(lambda:validate(broken))
    no(lambda:apply(replay,statements[0]['sql']))
    yes(digest({})!=statements[1]['prefix_before_sha256'])
    yes(match_prefix({},manifest)==0);yes(match_prefix(state,manifest)==len(statements))
    partial={}
    for s in statements[:17]:apply(partial,s['sql'])
    yes(match_prefix(partial,manifest)==17)
    hole=copy.deepcopy(state);hole.pop('cash_refunds');no(lambda:match_prefix(hole,manifest))
    unexpected=copy.deepcopy(partial);unexpected['alien']=empty();no(lambda:match_prefix(unexpected,manifest))
    bad_order=copy.deepcopy(state);bad_order['users']['column_order'].reverse();no(lambda:match_prefix(bad_order,manifest))
    counts={k:sum(len(t[k]) for t in state.values()) for k in ['columns','indexes','foreign_keys','checks']}
    counts['unique_indexes']=sum(i['unique'] for t in state.values() for i in t['indexes'].values())
    save('selftest.json',{'passed':True,'assertions_passed':checks,'assertions_failed':0,'sql_executed':0,'pdo_drivers':0,'tables_planned':len(state),'statements':len(statements),'phases':{p:sum(s['phase']==p for s in statements) for p in sorted({s['phase'] for s in statements})},'definition_counts_offline':counts,'warning':'Compilation and virtual-state tests do not prove MySQL acceptance or effective constraints.'})
    print(json.dumps({'statements':len(statements),'tables':len(state),'assertions':checks,'manifest_sha256':manifest['logical_sha256']}))

if __name__=='__main__':build()
