<?php
declare(strict_types=1);
namespace Resurrection\Http;
if (!\defined('RESURRECTION_ENTRY') && \PHP_SAPI !== 'cli') { \http_response_code(404); exit; }

/** Typed allowlist for the shipped Drinks editor, independent of posted field names. */
final class DrinkInput
{
    /** The texts and how many letters each holds. */
    public const TEXTS = ['name'=>25,'remarks'=>6000,'buffname'=>50,'buffroundmsg'=>75,'buffwearoff'=>75,'buffeffectfailmsg'=>255,'buffeffectnodmgmsg'=>255,'buffeffectmsg'=>255];
    /**
     * The whole numbers, [lowest, highest]. A buff lasts 1 round at least, or -1 for all day (src/Game/BuffState.php), and no more than its
     * column holds. Until maintenance task 81 a 0 was saved, and the player who ordered the drink met the refusal.
     */
    public const RANGES = ['costperlevel'=>[0,2147483647],'hpchance'=>[0,10],'turnchance'=>[0,10],
        'alwayshp'=>[0,1],'alwaysturn'=>[0,1],'drunkeness'=>[0,100],'harddrink'=>[0,1],
        'hpmin'=>[-20,20],'hpmax'=>[-20,20],'hppercent'=>[-25,25],'turnmin'=>[-5,5],'turnmax'=>[-5,5],'buffrounds'=>[-1,127]];
    /** The buff's modifiers: plain numbers, none below 0, as no mount's is (until maintenance task 81 one was saved, and nobody could order the drink). */
    public const MODIFIERS = ['buffatkmod','buffdefmod','buffdmgmod','buffdmgshield'];

    /** One field's value as it is stored, or an exception for one it can't hold. */
    public static function value(string $key, string $value): int|string
    {
        if (isset(self::TEXTS[$key])) {
            if (!mb_check_encoding($value,'UTF-8') || mb_strlen($value,'UTF-8')>self::TEXTS[$key]) { throw new \InvalidArgumentException('Invalid drink text.'); }
            return $value;
        }
        if (isset(self::RANGES[$key])) {
            [$min,$max]=self::RANGES[$key];
            $number=Input::integer([$key=>$value],$key,0,$min);
            if ($number>$max || ($key==='buffrounds' && $number===0)) { throw new \InvalidArgumentException('Invalid drink value.'); }
            return $number;
        }
        if (!in_array($key,self::MODIFIERS,true)) { throw new \InvalidArgumentException('Unknown drink field.'); }
        if ($value==='') $value='0';
        if (!preg_match('/\A(?:(?:0|[1-9][0-9]{0,5})(?:\.[0-9]{1,6})?|\.[0-9]{1,6})\z/',$value)) { throw new \InvalidArgumentException('Invalid drink modifier.'); }
        return $value;
    }

    /** @param array<string,mixed> $post
     * @return array<string,int|string>
     */
    public static function parse(array $post): array
    {
        $fields=[...array_keys(self::TEXTS),...array_keys(self::RANGES),...self::MODIFIERS];
        if (array_diff(array_keys($post),[...$fields,'drinkid','csrf_token','action_token','showFormTabIndex'])!==[]) { throw new \InvalidArgumentException('Unknown drink field.'); }
        $values=[];
        foreach ($fields as $key) $values[$key]=self::value($key,Input::string($post,$key,$key==='buffrounds' ? '1' : (isset(self::TEXTS[$key]) ? '' : '0')));
        if ($values['hpmin']>$values['hpmax'] || $values['turnmin']>$values['turnmax']) { throw new \InvalidArgumentException('Invalid drink range.'); }
        return $values;
    }
}
