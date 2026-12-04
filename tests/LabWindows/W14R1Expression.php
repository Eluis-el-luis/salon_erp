<?php
declare(strict_types=1);

/** Restricted expression AST only: never executes SQL. Representation provenance is explicit. */
final class W14R1Expression
{
    private array $tokens=[];
    private int $position=0;
    private int $depth=0;

    public static function tree(string $text,string $representation='sql'):array
    {
        if(!in_array($representation,['sql','information_schema'],true))throw new RuntimeException('Unknown expression representation');
        try{return self::sql($text);}catch(RuntimeException $rawError){
            if($representation!=='information_schema')throw $rawError;
        }
        // MySQL metadata may encode a complete SQL expression one extra layer.
        // Decode only that labelled representation, once, with a canonical round-trip.
        $decoded='';$changed=false;
        for($i=0;$i<strlen($text);$i++){
            if($text[$i]!=="\\"){$decoded.=$text[$i];continue;}
            $next=$text[++$i]??'';
            if(!in_array($next,["\\","'"],true))throw new RuntimeException('Unknown metadata representation escape');
            $decoded.=$next;$changed=true;
        }
        $encoded='';for($i=0;$i<strlen($decoded);$i++){if(in_array($decoded[$i],["\\","'"],true))$encoded.="\\";$encoded.=$decoded[$i];}
        if(!$changed||$encoded!==$text)throw new RuntimeException('Noncanonical metadata representation');
        return self::sql($decoded);
    }
    private static function sql(string $text):array
    {
        if(strlen($text)>8192)throw new RuntimeException('Expression length limit');
        $p=new self;$i=0;$n=strlen($text);
        while($i<$n){
            if(ctype_space($text[$i])){$i++;continue;}
            if(count($p->tokens)>512)throw new RuntimeException('Expression token limit');
            if($text[$i]==='`'){
                $end=strpos($text,'`',$i+1);if($end===false)throw new RuntimeException('Unclosed identifier');$id=substr($text,$i+1,$end-$i-1);
                if(!preg_match('/^[a-z_][a-z_0-9]*$/iD',$id))throw new RuntimeException('Identifier outside expression contract');$p->tokens[]=['identifier',strtolower($id)];$i=$end+1;continue;
            }
            $charset=false;
            if(preg_match('/\G_utf8mb4(?=\')/Ai',$text,$m,0,$i)){$charset=true;$i+=strlen($m[0]);}
            if($text[$i]==="'"){
                $i++;$value='';$closed=false;
                while($i<$n){$c=$text[$i++];if($c==="'"){
                    if(($text[$i]??null)==="'"){$value.="'";$i++;continue;}$closed=true;break;
                }
                if($c==="\\"){$c=$text[$i++]??'';$value.=match($c){"'"=>"'",'"'=>'"',"\\"=>"\\",'n'=>"\n",'r'=>"\r",'t'=>"\t",'0'=>"\0",'b'=>"\x08",'Z'=>"\x1a",default=>throw new RuntimeException('Unknown SQL literal escape')};}
                else $value.=$c;
                }
                if(!$closed)throw new RuntimeException('Unclosed SQL literal');
                $p->tokens[]=['string',$value];continue;
            }
            if($charset)throw new RuntimeException('Charset without literal');
            if(preg_match('/\G([a-z_][a-z_0-9]*|[0-9]+|<>|<=|>=|[()=<>+\-])/Ai',$text,$m,0,$i)){
                $v=strtolower($m[1]);$i+=strlen($m[0]);$kind=ctype_digit($v)?'number':(preg_match('/^[a-z_]/',$v)?'word':'symbol');
                $p->tokens[]=[$kind,$kind==='number'?(ltrim($v,'0')?:'0'):$v];continue;
            }
            throw new RuntimeException('Unknown expression token');
        }
        $ast=$p->expression();if($p->position!==count($p->tokens))throw new RuntimeException('Unexpected expression tail');return $ast;
    }
    private function peek():?string{$t=$this->tokens[$this->position]??null;return $t&&in_array($t[0],['word','symbol'],true)?$t[1]:null;}
    private function take(?string $expected=null):array
    {
        $token=$this->tokens[$this->position++]??throw new RuntimeException('Truncated expression');
        if($expected!==null&&(!in_array($token[0],['word','symbol'],true)||$token[1]!==$expected))throw new RuntimeException('Expression syntax mismatch');return $token;
    }
    private function expression(int $minimum=0):array
    {
        if(++$this->depth>64)throw new RuntimeException('Expression depth limit');
        [$kind,$v]=$this->take();
        if($kind==='symbol'&&$v==='('){$left=$this->expression();$this->take(')');}
        elseif($kind==='symbol'&&$v==='-')$left=['neg',$this->expression(5)];
        elseif($kind==='word'&&$v==='case'){$this->take('when');$when=$this->expression();$this->take('then');$yes=$this->expression();$this->take('else');$no=$this->expression();$this->take('end');$left=['case',$when,$yes,$no];}
        elseif($kind==='string'||$kind==='number')$left=[$kind,$v];
        elseif($kind==='identifier'||($kind==='word'&&!in_array($v,['when','then','else','end','and','or','is','not'],true)))$left=[$kind==='word'&&$v==='null'?'null':'identifier',$v];
        else throw new RuntimeException('Unexpected expression atom');
        $precedence=['or'=>1,'and'=>2,'is'=>3,'='=>3,'<>' =>3,'<'=>3,'>'=>3,'<='=>3,'>='=>3,'+'=>4,'-'=>4];
        while(($op=$this->peek())!==null&&isset($precedence[$op])&&$precedence[$op]>=$minimum){
            $this->take();$level=$precedence[$op];
            if($op==='is'){$not=$this->peek()==='not';if($not)$this->take();$this->take('null');$left=['isnull',$left,$not];}
            else{$right=$this->expression($level+1);$left=in_array($op,['and','or'],true)?array_merge([$op],$left[0]===$op?array_slice($left,1):[$left],$right[0]===$op?array_slice($right,1):[$right]):[$op,$left,$right];}
        }
        $this->depth--;return $left;
    }
}
