<?php

declare(strict_types=1);

require_once __DIR__.'/StaffTestHelpers.php';

use App\Enums\AttendanceStatus;
use App\Enums\PunchDirection;
use App\Enums\PunchSource;
use App\Models\AttendanceDay;
use App\Models\AttendancePunch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

const HIKVISION_TOKEN = 'test-token-0123456789abcdefghijklmnopqrstuv';

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(sast('2027-06-14 23:30'));
    config([
        'services.hikvision.enabled' => true,
        'services.hikvision.token' => HIKVISION_TOKEN,
        'services.hikvision.device_serial' => 'GL0000001',
    ]);
});

/**
 * @return array<string, mixed>
 */
function hikvisionEvent(string $personId, string $dateTime, string $status = 'checkIn', int $major = 5): array
{
    return [
        'ipAddress' => '192.168.1.10',
        'dateTime' => $dateTime,
        'eventType' => 'AccessControllerEvent',
        'AccessControllerEvent' => [
            'deviceName' => 'Front door',
            'majorEventType' => $major,
            'subEventType' => 75,
            'name' => 'Person Name',
            'employeeNoString' => $personId,
            'currentVerifyMode' => 'cardOrFaceOrFp',
            'attendanceStatus' => $status,
            'serialNo' => 101,
            'picturesNumber' => 1,
        ],
    ];
}

function hikvisionUrl(string $token = HIKVISION_TOKEN): string
{
    return route('webhooks.hikvision', ['token' => $token]);
}

it('ATT-01 records clock-ins and clock-outs pushed by the terminal and works out the day', function (): void {
    $employee = activeEmployee(clockId: '3');
    rosterOn($employee, dayShift());

    $this->postJson(hikvisionUrl(), hikvisionEvent('3', '2027-06-14T07:58:10+02:00'))->assertOk()->assertJson(['recorded' => 1]);
    $this->postJson(hikvisionUrl(), hikvisionEvent('3', '2027-06-14T16:05:00+02:00', 'checkOut'))->assertOk()->assertJson(['recorded' => 1]);

    $punches = AttendancePunch::query()->orderBy('punched_at')->get();

    expect($punches)->toHaveCount(2)
        ->and($punches[0]->source)->toBe(PunchSource::Hikvision)
        ->and($punches[0]->employee_id)->toBe($employee->id)
        ->and($punches[0]->device_serial)->toBe('GL0000001')
        ->and($punches[0]->direction)->toBe(PunchDirection::In)
        ->and($punches[0]->punched_at->equalTo(sast('2027-06-14 07:58:10')))->toBeTrue()
        ->and($punches[1]->direction)->toBe(PunchDirection::Out)
        ->and(AttendanceDay::query()->where('employee_id', $employee->id)->whereDate('work_date', '2027-06-14')->value('status'))->toBe(AttendanceStatus::Worked);
});

it('ATT-01 reads a multipart event and never keeps the picture or the name (DEC-07)', function (): void {
    activeEmployee(clockId: '7');

    $this->post(hikvisionUrl(), [
        'event_log' => json_encode(hikvisionEvent('7', '2027-06-14T08:00:00+02:00')),
        'Picture' => UploadedFile::fake()->image('face.jpg'),
    ])->assertOk()->assertJson(['recorded' => 1]);

    $raw = AttendancePunch::query()->sole()->raw;

    expect($raw)->not->toHaveKeys(['name', 'deviceName', 'picturesNumber'])
        ->and($raw['employeeNoString'])->toBe('7');
});

it('ATT-02 stores an event sent twice only once', function (): void {
    activeEmployee(clockId: '3');
    $event = hikvisionEvent('3', '2027-06-14T07:58:10+02:00');

    $this->postJson(hikvisionUrl(), $event)->assertJson(['recorded' => 1]);
    $this->postJson(hikvisionUrl(), $event)->assertOk()->assertJson(['recorded' => 0]);

    expect(AttendancePunch::query()->count())->toBe(1);
});

it('ATT-01 keeps punches for a person not yet linked to an employee', function (): void {
    $this->postJson(hikvisionUrl(), hikvisionEvent('99', '2027-06-14T08:00:00+02:00'))->assertJson(['recorded' => 1]);

    expect(AttendancePunch::query()->sole()->employee_id)->toBeNull();
});

it('ATT-01 ignores events that are not punches', function (array $event): void {
    $this->postJson(hikvisionUrl(), $event)->assertOk()->assertJson(['recorded' => 0]);

    expect(AttendancePunch::query()->count())->toBe(0);
})->with([
    'heartbeat' => [['eventType' => 'heartBeat', 'dateTime' => '2027-06-14T08:00:00+02:00']],
    'failed attempt without a person' => [hikvisionEvent('', '2027-06-14T08:00:00+02:00')],
    'not an access event' => [hikvisionEvent('3', '2027-06-14T08:00:00+02:00', major: 3)],
]);

it('ATT-01 refuses a wrong link, and everything while the receiver is off', function (): void {
    $event = hikvisionEvent('3', '2027-06-14T08:00:00+02:00');

    $this->postJson(hikvisionUrl('wrong-token-0123456789abcdefghijklmnopqrstu'), $event)->assertNotFound();

    config(['services.hikvision.enabled' => false]);
    $this->postJson(hikvisionUrl(), $event)->assertNotFound();

    config(['services.hikvision.enabled' => true, 'services.hikvision.token' => 'short']);
    $this->postJson(hikvisionUrl('short'), $event)->assertNotFound();

    expect(AttendancePunch::query()->count())->toBe(0);
});
