<?php

declare(strict_types=1);

namespace Tests\Concerns;

trait BuildsGtfsFeed
{
    /**
     * A tiny feed: route 242 has two trips (one on weekdays, one on a calendar-less
     * night service running past midnight); route 268 must be ignored.
     *
     * @param  array<string, string>  $overrides  file name => contents
     * @return array<string, string>
     */
    protected function gtfsFeedEntries(array $overrides = []): array
    {
        return [
            'routes.txt' => <<<'CSV'
                route_id,route_short_name
                "242","242"
                "268","268"
                CSV,
            'trips.txt' => <<<'CSV'
                route_id,service_id,trip_id,trip_headsign,direction_id
                "242","WD","t1","Gl.kolodvor",1
                "242","NIGHT","t2",,
                "268","WD","t3","V. Gorica",0
                CSV,
            'stops.txt' => <<<'CSV'
                stop_id,stop_name,stop_lat,stop_lon
                "A","Podbrežje okretište",45.767264,15.973458
                "B","Bundek",,
                "C","Other stop",45.8,15.9
                CSV,
            'stop_times.txt' => <<<'CSV'
                trip_id,arrival_time,departure_time,stop_id,stop_sequence
                "t1","07:00:00","07:00:00","A",1
                "t1","07:05:00","07:05:00","B",2
                "t2","24:30:00","24:30:00","A",1
                "t2","24:35:00",,"B",2
                "t3","08:00:00","08:00:00","C",1
                CSV,
            'calendar.txt' => <<<'CSV'
                service_id,monday,tuesday,wednesday,thursday,friday,saturday,sunday,start_date,end_date
                "WD",1,1,1,1,1,0,0,20261101,20271231
                "WE",0,0,0,0,0,1,1,20261101,20271231
                CSV,
            'calendar_dates.txt' => <<<'CSV'
                service_id,date,exception_type
                "WD",20261225,2
                "NIGHT",20261224,1
                "WE",20261225,1
                CSV,
            ...$overrides,
        ];
    }
}
