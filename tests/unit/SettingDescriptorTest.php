<?php
use PHPUnit\Framework\TestCase;
use Resurrection\Http\SettingDescriptor;
final class SettingDescriptorTest extends TestCase {
    public function testDeclaredTypesAndBounds(): void {
        $schema=SettingDescriptor::declare(['Section,title','yes'=>'Enabled,bool|1','count'=>'Count,int|0','bounded'=>'Bounded,range,1,20,1|10','decimal'=>'Modifier,floatrange,.1,2,.05|.75','choice'=>'Mode,enum,a,First,b,Second|a','text'=>'Name','amount'=>'Adjustment,amount|-10%','hidden'=>'Read only,viewonly']);
        self::assertCount(7,$schema);
        self::assertSame('1',$schema['yes']['default']);
        foreach (['yes'=>'0','count'=>'2147483647','bounded'=>'20','decimal'=>'.75','choice'=>'b','text'=>"O'Reilly \\ <script>é"] as $key=>$value) self::assertSame($value,SettingDescriptor::value($schema[$key],$value));
        foreach ([['yes','true'],['yes','2'],['count','1e2'],['count','2147483648'],['bounded','0'],['bounded','21'],['decimal','INF'],['decimal','2.1'],['choice','c'],['text',str_repeat('x',256)],['amount','1%%'],['amount','1e3%'],['text',[]],['text',"bad\0text"]] as [$key,$value]) {
            try { SettingDescriptor::value($schema[$key],$value); self::fail('Accepted invalid value.'); } catch (InvalidArgumentException $error) { self::assertNotSame('',$error->getMessage()); }
        }
        self::assertSame('-10%',SettingDescriptor::value($schema['amount'],'-10%'));
        self::assertSame('25',SettingDescriptor::value($schema['amount'],'25'));
        self::assertSame(['yes'=>'0'],SettingDescriptor::patch($schema,['csrf_token'=>'x','action_token'=>'y','yes'=>'0']));
        $this->expectException(InvalidArgumentException::class);
        SettingDescriptor::patch($schema,['undeclared'=>'1']);
    }
    /** Maintenance task 89: the length a declaration gives, in bytes, or 255 letters where it gives none. */
    public function testATextHoldsWhatItsDeclarationGivesOr255Letters(): void {
        $schema=SettingDescriptor::declare(['plain'=>'Name','text'=>'Name,text','string'=>'Name,string','short'=>'Name,string,40','long'=>'Name,string,1000','lines'=>'Name,textarea','count'=>'Count,int']);
        self::assertSame(['plain'=>null,'text'=>null,'string'=>null,'short'=>40,'long'=>1000,'lines'=>4096,'count'=>null],array_map(static fn (array $descriptor): ?int => $descriptor['length'],$schema));
        $takes=static function (string $key,string $value) use ($schema): bool {
            try { return SettingDescriptor::value($schema[$key],$value)===$value; } catch (InvalidArgumentException) { return false; }
        };
        foreach (['x','é','龍','🐉'] as $letter) foreach (['plain','text','string'] as $key) self::assertSame([true,false],[$takes($key,str_repeat($letter,255)),$takes($key,str_repeat($letter,256))],$key.' '.$letter);
        self::assertSame([true,false,true,false],[$takes('short',str_repeat('x',40)),$takes('short',str_repeat('x',41)),$takes('short',str_repeat('é',20)),$takes('short',str_repeat('é',21))]);
        self::assertSame([true,false,true,false],[$takes('long',str_repeat('é',500)),$takes('long',str_repeat('é',501)),$takes('lines',str_repeat('é',2048)),$takes('lines',str_repeat('é',2049))]);
    }
    public function testUnsupportedDescriptorsFailClosed(): void {
        $this->expectException(DomainException::class);
        SettingDescriptor::declare(['arbitrary'=>'Code,executable']);
    }
}
