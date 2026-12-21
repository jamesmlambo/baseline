<?php

declare(strict_types=1);

namespace App\Services\Staff\Attendance;

use App\Enums\PunchDirection;
use App\Enums\PunchSource;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * ATT-01: turns one event pushed by the Hikvision terminal's "HTTP Listening" setting into a
 * punch. Only access-control events that name a person are punches; heartbeats, door events and
 * failed attempts are ignored. Only the fields listed in KEPT are stored: names, pictures and
 * other biometric data never leave the device (DEC-07).
 *
 * The event layout follows Hikvision's ISAPI "AccessControllerEvent" format. It must still be
 * confirmed on the installed firmware (docs/HIKVISION_POC.md).
 */
class HikvisionEventReader
{
    /** Access-control events (major type 5). */
    private const MAJOR_EVENT = 5;

    private const KEPT = ['majorEventType', 'subEventType', 'employeeNoString', 'attendanceStatus', 'currentVerifyMode', 'serialNo', 'cardReaderNo'];

    /**
     * @param  array<string, mixed>  $event  the decoded JSON body of one pushed event
     */
    public function read(array $event, string $deviceSerial): ?PunchData
    {
        $details = $event['AccessControllerEvent'] ?? null;

        if (($event['eventType'] ?? null) !== 'AccessControllerEvent' || ! is_array($details)) {
            return null;
        }

        $personId = trim((string) ($details['employeeNoString'] ?? $details['employeeNo'] ?? ''));

        if ($personId === '' || (int) ($details['majorEventType'] ?? 0) !== self::MAJOR_EVENT) {
            return null;
        }

        $time = trim((string) ($event['dateTime'] ?? ''));

        if ($time === '') {
            return null;
        }

        try {
            $punchedAt = CarbonImmutable::parse($time, 'Africa/Johannesburg');
        } catch (Throwable) {
            return null;
        }

        $raw = array_intersect_key($details, array_flip(self::KEPT));
        $raw['dateTime'] = $time;

        return new PunchData(
            PunchSource::Hikvision,
            $personId,
            $punchedAt,
            $this->direction((string) ($details['attendanceStatus'] ?? '')),
            $deviceSerial,
            isset($details['currentVerifyMode']) ? mb_substr((string) $details['currentVerifyMode'], 0, 32) : null,
            $raw,
        );
    }

    private function direction(string $status): PunchDirection
    {
        return match ($status) {
            'checkIn', 'overtimeIn' => PunchDirection::In,
            'checkOut', 'overtimeOut' => PunchDirection::Out,
            default => PunchDirection::Unknown,
        };
    }
}
