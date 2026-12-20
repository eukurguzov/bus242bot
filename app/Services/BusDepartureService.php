<?php

declare(strict_types=1);

namespace App\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BusDepartureService
{
    private const TIMEZONE = 'Europe/Zagreb';

    /**
     * Returns the next departures from a stop, soonest first. Departures at the given
     * minute are included. Trips of yesterday's service day are checked too, because
     * GTFS times such as 24:30:00 fall after midnight.
     *
     * @return Collection<int, array{trip_id: string, headsign: string|null, departs_at: CarbonImmutable}>
     */
    public function getNextDepartures(string $stopId, CarbonInterface $dateTime, int $limit = 5): Collection
    {
        $now = CarbonImmutable::instance($dateTime)->setTimezone(self::TIMEZONE);

        return collect([$now->startOfDay()->subDay(), $now->startOfDay()])
            ->flatMap(fn (CarbonImmutable $serviceDate): Collection => $this->departuresOnServiceDate($stopId, $serviceDate))
            ->filter(fn (array $departure): bool => $departure['departs_at']->greaterThanOrEqualTo($now->startOfMinute()))
            ->sortBy(fn (array $departure): int => $departure['departs_at']->getTimestamp())
            ->take($limit)
            ->values();
    }

    /**
     * @return Collection<int, array{trip_id: string, headsign: string|null, departs_at: CarbonImmutable}>
     */
    private function departuresOnServiceDate(string $stopId, CarbonImmutable $serviceDate): Collection
    {
        $serviceIds = $this->activeServiceIds($serviceDate);

        if ($serviceIds->isEmpty()) {
            return collect();
        }

        $serviceDayStart = $serviceDate->setTime(12, 0)->subHours(12);

        return DB::table('stop_times')
            ->join('trips', 'trips.trip_id', '=', 'stop_times.trip_id')
            ->where('stop_times.stop_id', $stopId)
            ->whereIn('trips.service_id', $serviceIds)
            ->whereNotNull('stop_times.departure_time')
            ->get(['stop_times.trip_id', 'stop_times.departure_time', 'trips.trip_headsign'])
            ->map(fn (object $row): array => [
                'trip_id' => $row->trip_id,
                'headsign' => $row->trip_headsign,
                'departs_at' => $serviceDayStart->addSeconds($this->gtfsTimeToSeconds($row->departure_time)),
            ]);
    }

    /**
     * @return Collection<int, string>
     */
    private function activeServiceIds(CarbonImmutable $date): Collection
    {
        $dateString = $date->toDateString();

        $regularServiceIds = DB::table('services')
            ->where('start_date', '<=', $dateString)
            ->where('end_date', '>=', $dateString)
            ->where(strtolower($date->englishDayOfWeek), true)
            ->pluck('service_id');

        $exceptionTypes = DB::table('service_exceptions')
            ->where('date', $dateString)
            ->pluck('exception_type', 'service_id');

        $addedServiceIds = $exceptionTypes->filter(fn (int|string $type): bool => (int) $type === 1)->keys();
        $removedServiceIds = $exceptionTypes->filter(fn (int|string $type): bool => (int) $type === 2)->keys();

        return $regularServiceIds->merge($addedServiceIds)->diff($removedServiceIds)->unique()->values();
    }

    private function gtfsTimeToSeconds(string $time): int
    {
        [$hours, $minutes, $seconds] = array_map('intval', explode(':', $time));

        return $hours * 3600 + $minutes * 60 + $seconds;
    }
}
