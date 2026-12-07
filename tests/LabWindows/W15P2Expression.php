<?php
declare(strict_types=1);
/** Closed expression grammar for the approved CHECK/generated definitions. Never SQL execution. */
final class W15P2Expression
{
    private array $t=[];private int $p=0;private int $depth=0;
    public static function tree(string $s,string $representation='sql'):array
    {
        if(!in_array($representation,['sql','metadata'],true))throw new RuntimeException('Expression provenance');
        try{return self::raw($s);}catch(RuntimeException $e){if($representation!=='metadata')throw $e;}
        $d='';for($i=0;$i<strlen($s);$i++){
            if($s[$i]!=='\\'){$d.=$s[$i];continue;}
            $n=$s[++$i]??'';if(!in_array($n,["'",'\\'],true))throw new RuntimeException('Metadata escape');$d.=$n;
        }
        $r='';for($i=0;$i<strlen($d);$i++){$c=$d[$i];if(in_array($c,["'",'\\'],true))$r.='\\';$r.=$c;}
        if($s===$d||$r!==$s)throw new RuntimeException('Metadata round-trip');return self::raw($d);
    }
    public static function number(string $s):string
    {
        if(!preg_match('/^-?\d+(?:\.\d+)?$/D',$s))throw new RuntimeException('Exact number');
        $negative=str_starts_with($s,'-');$s=ltrim($s,'-');$a=explode('.',$s);$int=ltrim($a[0],'0')?:'0';$frac=rtrim($a[1]??'','0');
        return ($negative&&($int!=='0'||$frac!=='')?'-':'').$int.($frac!==''?'.'.$frac:'');
    }
    private static function raw(string $s):array
    {
        if(strlen($s)>12000)throw new RuntimeException('Expression size');$o=new self;$i=0;$len=strlen($s);
        while($i<$len){
            if(ctype_space($s[$i])){$i++;continue;}
            if(count($o->t)>1500)throw new RuntimeException('Token limit');
            if($s[$i]==='`'){$end=strpos($s,'`',$i+1);if($end===false)throw new RuntimeException('Identifier quote');$v=substr($s,$i+1,$end-$i-1);if(!preg_match('/^[a-z_][a-z_0-9]*$/iD',$v))throw new RuntimeException('Identifier');$o->t[]=['id',strtolower($v)];$i=$end+1;continue;}
            if(preg_match('/\G_utf8mb4(?=\')/Ai',$s,$m,0,$i))$i+=strlen($m[0]);
            if($s[$i]==="'"){
                $i++;$v='';$closed=false;while($i<$len){$c=$s[$i++];if($c==="'"){if(($s[$i]??'')==="'"){$i++;$v.="'";continue;}$closed=true;break;}
                    if($c==='\\'){$c=$s[$i++]??'';$v.=match($c){"'"=>"'",'"'=>'"','\\'=>'\\','n'=>"\n",'r'=>"\r",'t'=>"\t",'0'=>"\0",default=>throw new RuntimeException('Literal escape')};}else$v.=$c;
                }if(!$closed)throw new RuntimeException('Literal quote');$o->t[]=['str',$v];continue;
            }
            if(!preg_match('/\G([a-z_][a-z_0-9]*|[0-9]+(?:\.[0-9]+)?|<>|<=|>=|[(),=<>+*\-])/Ai',$s,$m,0,$i))throw new RuntimeException('Unknown expression token');
            $v=strtolower($m[1]);$i+=strlen($m[0]);$o->t[]=preg_match('/^\d/',$v)?['num',self::number($v)]:[preg_match('/^[a-z_]/',$v)?'word':'sym',$v];
        }
        $a=$o->expr();if($o->p!==count($o->t))throw new RuntimeException('Expression tail');return $a;
    }
    private function peek():?string{$t=$this->t[$this->p]??null;return $t&&in_array($t[0],['word','sym'],true)?$t[1]:null;}
    private function take(?string $v=null):array{$t=$this->t[$this->p++]??throw new RuntimeException('Truncated expression');if($v!==null&&(!in_array($t[0],['word','sym'],true)||$t[1]!==$v))throw new RuntimeException('Expected '.$v);return $t;}
    private function expr(int $min=0):array
    {
        if(++$this->depth>90)throw new RuntimeException('Expression depth');[$kind,$v]=$this->take();
        if($v==='('&&$kind==='sym'){$a=$this->expr();$this->take(')');}
        elseif($v==='-'&&$kind==='sym')$a=['neg',$this->expr(6)];
        elseif($kind==='word'&&$v==='case'){$this->take('when');$w=$this->expr();$this->take('then');$yes=$this->expr();$this->take('else');$no=$this->expr();$this->take('end');$a=['case',$w,$yes,$no];}
        elseif($kind==='word'&&$v==='cast'){
            $this->take('(');$value=$this->expr();$this->take('as');$type=$this->take()[1];
            if($type==='signed'){if($this->peek()==='integer')$this->take();$spec=['signed'];}
            elseif($type==='decimal'){$this->take('(');$precision=$this->take();$this->take(',');$scale=$this->take();$this->take(')');if($precision[0]!=='num'||$scale[0]!=='num')throw new RuntimeException('CAST scale');$spec=['decimal',$precision[1],$scale[1]];}
            else throw new RuntimeException('CAST outside contract');$this->take(')');$a=['cast',$value,$spec];
        }
        elseif($kind==='word'&&in_array($v,['abs','floor'],true)&&$this->peek()==='('){$this->take('(');$a=['call',$v,$this->expr()];$this->take(')');}
        elseif(in_array($kind,['str','num'],true))$a=[$kind,$v];
        elseif($kind==='id'||($kind==='word'&&!in_array($v,['and','or','is','not','in','between','when','then','else','end','as'],true)))$a=[$v==='null'&&$kind==='word'?'null':'id',$v];
        else throw new RuntimeException('Expression atom');
        $prec=['or'=>1,'and'=>2,'is'=>3,'in'=>3,'between'=>3,'='=>3,'<>' =>3,'<'=>3,'>'=>3,'<='=>3,'>='=>3,'+'=>4,'-'=>4,'*'=>5];
        while(($op=$this->peek())!==null&&isset($prec[$op])&&$prec[$op]>=$min){$this->take();$level=$prec[$op];
            if($op==='is'){$not=$this->peek()==='not';if($not)$this->take();$this->take('null');$a=['isnull',$a,$not];}
            elseif($op==='in'){$this->take('(');$values=[$this->expr(4)];while($this->peek()===','){$this->take();$values[]=$this->expr(4);}$this->take(')');$a=['in',$a,$values];}
            elseif($op==='between'){$low=$this->expr(4);$this->take('and');$a=['between',$a,$low,$this->expr(4)];}
            else{$b=$this->expr($level+1);$a=in_array($op,['and','or'],true)?array_merge([$op],$a[0]===$op?array_slice($a,1):[$a],$b[0]===$op?array_slice($b,1):[$b]):[$op,$a,$b];}
        }
        $this->depth--;return $a;
    }
}
