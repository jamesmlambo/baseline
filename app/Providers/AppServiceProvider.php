<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\ActivityType;
use App\Models\Amenity;
use App\Models\Asset;
use App\Models\AttendanceDay;
use App\Models\AttendanceImport;
use App\Models\AttendancePunch;
use App\Models\BookingStatusHistory;
use App\Models\ChannelException;
use App\Models\CleaningEstimate;
use App\Models\Department;
use App\Models\DutyAssignment;
use App\Models\DutyTransfer;
use App\Models\Employee;
use App\Models\Faq;
use App\Models\GuestMessage;
use App\Models\GuestRequest;
use App\Models\KitchenTicket;
use App\Models\LeaveRequest;
use App\Models\MailMessage;
use App\Models\MaintenanceSchedule;
use App\Models\MenuCategoryRule;
use App\Models\Payment;
use App\Models\PublicHoliday;
use App\Models\RosterChange;
use App\Models\RosterPattern;
use App\Models\Service;
use App\Models\ServiceResource;
use App\Models\Shift;
use App\Models\StaffMessage;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskChecklistTemplate;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Models\WorkActivity;
use App\Models\WorkSchedule;
use App\Policies\DutyAssignmentPolicy;
use App\Policies\FrontDeskRecordPolicy;
use App\Policies\LeisureCatalogPolicy;
use App\Policies\OperationsRecordPolicy;
use App\Policies\PeopleRecordPolicy;
use App\Policies\WebsiteContentPolicy;
use App\Rules\CleanablePicture;
use App\Services\Notifications\AppPush\AppPushSender;
use App\Services\Notifications\AppPush\FcmAppPushSender;
use App\Services\Notifications\AppPush\LogAppPushSender;
use App\Services\Notifications\AppPush\StaffAppPushNotifier;
use App\Services\Notifications\CombinedPushNotifier;
use App\Services\Notifications\LogPushNotifier;
use App\Services\Notifications\PushAlerts;
use App\Services\Notifications\PushNotifier;
use App\Services\Notifications\StaffRealtime;
use App\Services\Notifications\WebPushNotifier;
use App\Services\Security\FileScanner;
use App\Services\Security\NullFileScanner;
use App\Services\Staff\StaffSync;
use App\Support\CleaningFilesystem;
use App\Support\TableColumnDefaults;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\MediaLibrary\MediaCollections\Filesystem as MediaLibraryFilesystem;
use Spatie\Permission\Events\RoleAttachedEvent;
use Spatie\Permission\Events\RoleDetachedEvent;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // SEC-08: pictures are cleaned before the media library stores them, never after.
        $this->app->bind(MediaLibraryFilesystem::class, CleaningFilesystem::class);

        // NOTIF-02 (approved 3 Dec 2026): real web push once VAPID keys are set (`php artisan push:keys`), the log driver until then.
        // MP-04: the same alerts also go to the staff phone app; only the log driver until a provider is approved.
        // MP-04, PEND-19: Firebase when a service-account key is configured, otherwise the log driver.
        $this->app->bind(AppPushSender::class, fn (): AppPushSender => FcmAppPushSender::fromConfig((array) config('services.fcm'), app('cache.store')) ?? new LogAppPushSender);
        $this->app->bind(PushNotifier::class, function (): PushNotifier {
            $keys = (array) config('services.webpush');
            $browser = filled($keys['public_key'] ?? null) && filled($keys['private_key'] ?? null)
                ? new WebPushNotifier((string) $keys['public_key'], (string) $keys['private_key'], (string) ($keys['subject'] ?? config('app.url')))
                : new LogPushNotifier;

            return new CombinedPushNotifier([$browser, new StaffAppPushNotifier(app(AppPushSender::class))]);
        });

        // SEC-08: no virus scanner connected yet; uploads are recorded as "not scanned".
        $this->app->bind(FileScanner::class, NullFileScanner::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // SEC-08 / OPS-MEM: a picture that could not be cleaned safely is refused where it is chosen.
        SpatieMediaLibraryFileUpload::configureUsing(fn (SpatieMediaLibraryFileUpload $upload) => $upload->rule(new CleanablePicture));

        // PHONE-02: an https site writes https links everywhere (also behind a proxy), so guest links sent by
        // WhatsApp, SMS and email are full secure addresses that open with one tap.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // Every list: sort and search by real (unencrypted) database fields.
        TableColumnDefaults::register();

        // MP-01: staff API sign-in, per email address and per internet address (password and 2FA guessing).
        RateLimiter::for('staff-sign-in', fn (Request $request): array => [
            Limit::perMinute(5)->by('staff-sign-in:'.mb_strtolower((string) $request->input('email'))),
            Limit::perMinute(20)->by('staff-sign-in-ip:'.$request->ip()),
        ]);
        RateLimiter::for('staff-send', fn (Request $request): Limit => Limit::perMinute(30)->by('staff-send:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('staff-api', fn (Request $request): Limit => Limit::perMinute(120)->by('staff-api:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('enquiries', fn (Request $request): Limit => Limit::perMinute(5)->by((string) $request->ip()));

        // Guest portal (GST-02): per-device limits on top of the per-stay limits in PortalAccess.
        RateLimiter::for('portal-codes', fn (Request $request): array => [
            Limit::perMinute(3)->by('portal-codes:'.$request->ip()),
            Limit::perHour(10)->by('portal-codes-hour:'.$request->ip()),
        ]);
        RateLimiter::for('portal-verify', fn (Request $request): Limit => Limit::perMinute(10)->by('portal-verify:'.$request->ip()));
        RateLimiter::for('portal-actions', fn (Request $request): Limit => Limit::perMinute(20)->by('portal-actions:'.$request->session()->getId()));
        // TV-02, TV-21: every room TV shares the lodge's internet address, so the per-address limits leave room for many TVs.
        RateLimiter::for('tv-pairing', fn (Request $request): array => [
            Limit::perMinute(20)->by('tv-pairing:'.$request->ip()),
            Limit::perHour(200)->by('tv-pairing-hour:'.$request->ip()),
        ]);
        RateLimiter::for('tv-pairing-status', fn (Request $request): array => [
            Limit::perMinute(30)->by('tv-pairing-status:'.$request->input('pairing_id')),
            Limit::perMinute(600)->by('tv-pairing-status-ip:'.$request->ip()),
        ]);
        // TV-10, TV-11: a guest can send at most 10 requests or messages a minute from one TV.
        RateLimiter::for('tv-guest-action', fn (Request $request): Limit => Limit::perMinute(10)->by('tv-guest-action:'.hash('sha256', (string) $request->bearerToken())));
        RateLimiter::for('tv-device', fn (Request $request): Limit => Limit::perMinute(120)->by('tv-device:'.hash('sha256', (string) $request->bearerToken())));

        Gate::policy(Faq::class, WebsiteContentPolicy::class);
        Gate::policy(Amenity::class, WebsiteContentPolicy::class);
        Gate::policy(GuestRequest::class, FrontDeskRecordPolicy::class);
        Gate::policy(GuestMessage::class, FrontDeskRecordPolicy::class);
        Gate::policy(Asset::class, OperationsRecordPolicy::class);
        Gate::policy(MaintenanceSchedule::class, OperationsRecordPolicy::class);
        Gate::policy(TaskChecklistTemplate::class, OperationsRecordPolicy::class);
        Gate::policy(CleaningEstimate::class, OperationsRecordPolicy::class);

        foreach ([Service::class, ServiceResource::class, MenuCategoryRule::class] as $leisureModel) {
            Gate::policy($leisureModel, LeisureCatalogPolicy::class);
        }

        foreach ([Employee::class, Department::class, Shift::class, RosterPattern::class, WorkSchedule::class, RosterChange::class, PublicHoliday::class, LeaveRequest::class, AttendanceDay::class, AttendancePunch::class, AttendanceImport::class] as $peopleModel) {
            Gate::policy($peopleModel, PeopleRecordPolicy::class);
        }

        // WFM-08..15: the task catalogue, duties and activity records are run by management only.
        foreach ([TaskCategory::class, TaskDefinition::class, DutyTransfer::class, ActivityType::class, WorkActivity::class] as $workforceModel) {
            Gate::policy($workforceModel, PeopleRecordPolicy::class);
        }

        Gate::policy(DutyAssignment::class, DutyAssignmentPolicy::class);

        // NOTIF-02: push alerts leave as soon as something they could be about is saved (the site may be asleep
        // between visits, so the minute job alone is not enough).
        foreach ([GuestRequest::class, GuestMessage::class, Task::class, StaffMessage::class, BookingStatusHistory::class, ChannelException::class, Payment::class, KitchenTicket::class, MailMessage::class, DutyTransfer::class, RosterChange::class, LeaveRequest::class] as $alertModel) {
            $alertModel::saved(fn () => PushAlerts::somethingChanged());
        }

        // MP-03: live "fetch again" signals for the staff apps.
        $this->app->scoped(StaffRealtime::class);
        Task::saved(fn (Task $task) => app(StaffRealtime::class)->taskSaved($task));
        // MP-05: tombstones for the apps' offline copies.
        Task::saved(fn (Task $task) => app(StaffSync::class)->taskSaved($task));
        Task::deleted(fn (Task $task) => app(StaffSync::class)->taskDeleted($task));
        StaffMessage::created(fn (StaffMessage $message) => app(StaffRealtime::class)->messageCreated($message));

        Event::listen(RoleAttachedEvent::class, function (RoleAttachedEvent $event): void {
            $this->logRoleChange($event->model, $event->rolesOrIds, 'role_attached');
        });

        Event::listen(RoleDetachedEvent::class, function (RoleDetachedEvent $event): void {
            $this->logRoleChange($event->model, $event->rolesOrIds, 'role_detached');
        });

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });
    }

    /**
     * Record role changes in the audit log (SEC-05, SEC-06).
     */
    private function logRoleChange(Model $subject, mixed $rolesOrIds, string $event): void
    {
        $ids = collect(is_iterable($rolesOrIds) ? $rolesOrIds : [$rolesOrIds])
            ->map(fn (mixed $role): mixed => $role instanceof Role ? $role->getKey() : $role)
            ->all();

        $names = Role::query()->whereIn('id', $ids)->pluck('name')->all();

        activity('roles')
            ->performedOn($subject)
            ->causedBy(auth()->user())
            ->event($event)
            ->withProperties(['roles' => $names])
            ->log($event === 'role_attached' ? 'Role assigned' : 'Role removed');
    }
}
