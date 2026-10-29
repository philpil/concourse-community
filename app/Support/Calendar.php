<?php
declare(strict_types=1);
namespace Concourse\Support;

/** Expand bounded views of the existing UTC event series without storing duplicate events. */
final class Calendar
{
    public static function range(array $query):?array
    {
        if(!isset($query['from'])&&!isset($query['to']))return null;
        $from=Input::date($query['from']??null);$to=Input::date($query['to']??null);
        HttpError::check($to>$from&&strtotime($to)-strtotime($from)<=62*86400,400,'Choose a calendar range of at most 62 days.');
        return [$from,$to];
    }
    public static function occurrences(array $event,string $from,string $to):array
    {
        $start=new \DateTimeImmutable($event['starts_at']);$end=new \DateTimeImmutable($event['ends_at']);
        $lower=strtotime($from);$upper=strtotime($to);$duration=$end->getTimestamp()-$start->getTimestamp();$repeat=$event['recurrence'];
        if($repeat==='none')return $start->getTimestamp()<$upper&&$end->getTimestamp()>$lower?[self::instance($event,$start,$duration)]:[];
        $near=(new \DateTimeImmutable('@'.max($start->getTimestamp(),$lower-$duration)))->setTimezone(new \DateTimeZone('UTC'));
        $index=match($repeat){'weekly'=>max(0,intdiv($near->getTimestamp()-$start->getTimestamp(),7*86400)-1),'monthly'=>max(0,((int)$near->format('Y')-(int)$start->format('Y'))*12+(int)$near->format('n')-(int)$start->format('n')-1),'yearly'=>max(0,(int)$near->format('Y')-(int)$start->format('Y')-1),default=>0};
        $out=[];
        for($attempt=0;$attempt<2100;$attempt++,$index++){
            if($repeat==='weekly')$date=$start->modify('+'.$index.' weeks');
            else{
                $month=$repeat==='monthly'?$start->modify('first day of this month')->modify('+'.$index.' months'):$start->setDate((int)$start->format('Y')+$index,(int)$start->format('n'),1);
                if($month->getTimestamp()>=$upper)break;
                // Match iCalendar rules: a 31st or leap day does not drift into the next month.
                if(!checkdate((int)$month->format('n'),(int)$start->format('j'),(int)$month->format('Y')))continue;
                $date=$month->setDate((int)$month->format('Y'),(int)$month->format('n'),(int)$start->format('j'));
            }
            if($date->getTimestamp()>=$upper)break;
            if($date->getTimestamp()+$duration>$lower)$out[]=self::instance($event,$date,$duration);
            HttpError::check(count($out)<=2000,400,'Too many event occurrences. Choose a shorter range.');
        }
        HttpError::check($attempt<2100,400,'Too many event occurrences. Choose a shorter range.');
        return $out;
    }
    private static function instance(array $event,\DateTimeImmutable $date,int $duration):array
    {
        return [...$event,'series_starts_at'=>$event['starts_at'],'series_ends_at'=>$event['ends_at'],'starts_at'=>$date->format('Y-m-d\TH:i:s\Z'),'ends_at'=>gmdate('Y-m-d\TH:i:s\Z',$date->getTimestamp()+$duration)];
    }
}
