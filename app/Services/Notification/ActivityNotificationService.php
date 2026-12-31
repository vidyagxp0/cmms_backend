<?php

namespace App\Services\Notification;

use App\Mail\ActivityNotification;
use App\Models\Activity;
use App\Models\RecordNotification;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class ActivityNotificationService
{
    private const COMPANY_NAME = 'Shilpa Medicare Pvt Ltd';

    private const INITIATOR = 'Initiator';
    private const ENG_HOD = 'HOD/Designee';
    private const USER_DEPARTMENT = 'User Department Reviewer';
    private const ENGINEERING = 'Engineering Department Reviewer';
    private const QA = 'QA Approver';
    private const EXECUTOR = 'Executor';

    private const KIND_CREATED = 'created';
    private const KIND_ACTION = 'action';
    private const KIND_UPDATE = 'update';
    private const KIND_CANCEL = 'cancel';

    /* activity id => roles to notify; a list containing the initiator is a final activity (information only) */
    private const ACTIVITY_ROLES = [
        /* calibration planner and management */
        1 => [self::ENG_HOD],
        3 => [self::USER_DEPARTMENT],
        5 => [self::QA],
        7 => [self::INITIATOR, self::ENG_HOD, self::USER_DEPARTMENT, self::QA],

        9 => [self::ENG_HOD],
        11 => [self::QA],
        13 => [self::EXECUTOR, self::ENG_HOD, self::QA],

        /* calibration addendum planner and management */
        15 => [self::ENG_HOD],
        17 => [self::USER_DEPARTMENT],
        19 => [self::QA],
        21 => [self::INITIATOR, self::ENG_HOD, self::USER_DEPARTMENT, self::QA],

        23 => [self::ENG_HOD],
        25 => [self::QA],
        27 => [self::EXECUTOR, self::ENG_HOD, self::QA],

        /* unplanned calibration planner and management */
        29 => [self::INITIATOR],

        31 => [self::ENG_HOD],
        33 => [self::QA],
        35 => [self::EXECUTOR, self::ENG_HOD, self::QA],

        /* preventive planner and management */
        37 => [self::ENG_HOD],
        39 => [self::USER_DEPARTMENT],
        41 => [self::QA],
        43 => [self::INITIATOR, self::ENG_HOD, self::USER_DEPARTMENT, self::QA],

        45 => [self::USER_DEPARTMENT],
        47 => [self::EXECUTOR],
        49 => [self::ENG_HOD],
        51 => [self::USER_DEPARTMENT],
        53 => [self::QA],
        55 => [self::EXECUTOR, self::USER_DEPARTMENT, self::ENG_HOD, self::QA],

        /* addendum preventive planner and management */
        57 => [self::ENG_HOD],
        59 => [self::USER_DEPARTMENT],
        61 => [self::QA],
        63 => [self::ENG_HOD, self::QA, self::INITIATOR, self::USER_DEPARTMENT],

        65 => [self::USER_DEPARTMENT],
        67 => [self::EXECUTOR],
        69 => [self::ENG_HOD],
        71 => [self::USER_DEPARTMENT],
        73 => [self::QA],
        75 => [self::EXECUTOR, self::USER_DEPARTMENT, self::ENG_HOD, self::QA],

        /* unplanned preventive planner and maintenance */
        77 => [self::INITIATOR],

        79 => [self::EXECUTOR],
        81 => [self::ENG_HOD],
        83 => [self::QA],
        85 => [self::EXECUTOR, self::ENG_HOD, self::QA],

        /* instrument master */
        87 => [self::ENG_HOD],
        89 => [self::QA],
        91 => [self::INITIATOR, self::ENG_HOD, self::QA],
        
        /* field instrument master */
        93 => [self::ENG_HOD],
        95 => [self::QA],
        97 => [self::INITIATOR, self::ENG_HOD, self::QA],
        
        /* spare instrument master */
        99 => [self::ENG_HOD],
        101 => [self::QA],
        103 => [self::INITIATOR, self::ENG_HOD, self::QA],
        
        /* equipment master */
        105 => [self::ENG_HOD],
        107 => [self::QA],
        109 => [self::INITIATOR, self::ENG_HOD, self::QA],
    ];

    /* cancel activities notify every active user */
    private const CANCEL_ACTIVITY_IDS = [
        2, 10, 16, 24, 30, 32, 38, 46,
        58, 66, 78, 80, 88, 94, 100, 106
    ];

    /* notify all the users sharing the same role as the initiator */
    public static function notifyCreated(
        Model $record,
        int $initiatorId,
        ?User $performedBy = null
    ): void
    {
        try {
            $record->loadMissing(['process', 'stage']);

            if (!$record->stage) {
                return;
            }

            $initiator = User::with('roles')->find($initiatorId);

            if (!$initiator) {
                \Log::warning('CREATION NOTIFICATION: Initiator not found', [
                    'initiator_id' => $initiatorId,
                    'record_id' => $record->getKey(),
                ]);

                return;
            }

            $roles = self::resolveCreatorRoles($initiator);

            if (empty($roles)) {
                return;
            }

            foreach (self::findUsers($roles) as $user) {
                $role = $user->roles
                    ->pluck('name')
                    ->intersect($roles)
                    ->first();

                if (!$role) {
                    continue;
                }

                self::deliver(
                    self::KIND_CREATED,
                    $user,
                    $role,
                    $record,
                    null,
                    $performedBy ?? $initiator,
                    null
                );
            }
        } catch (\Throwable $e) {
            self::logError('CREATION NOTIFICATION ERROR', $e);
        }
    }

    /* role names of the user creating the record; falls back to Initiator when there is no logged-in user (jobs, seeders) */
    private static function resolveCreatorRoles(User $initiator): array
    {
        $initiator->loadMissing('roles');

        return $initiator->roles
            ->pluck('name')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /* call after a stage move is committed: closes the work of the stage that was left, then notifies the next roles */
    public static function notify(Model $record, Activity $activity, ?string $comment = null): void
    {
        try {
            $activity->loadMissing(['fromStage', 'toStage']);
            $performedBy = Auth::user();
            self::completePending($record, $activity->fromStage?->id, $performedBy);
            if (!$activity->toStage) {
                return;
            }
            $isCancel = in_array($activity->id, self::CANCEL_ACTIVITY_IDS, true);
            $roles = $isCancel ? [] : (self::ACTIVITY_ROLES[$activity->id] ?? []);
            if (!$isCancel && empty($roles)) {
                return;
            }
            $kind = match (true) {
                $isCancel => self::KIND_CANCEL,
                $activity->toStage->name === 'Closed - Done' => self::KIND_UPDATE,
                default => self::KIND_ACTION,
            };
            foreach (self::findUsers($roles) as $user) {
                $role = $roles ? ($user->roles->pluck('name')->intersect($roles)->first() ?? $roles[0]) : 'All users';
                self::deliver($kind, $user, $role, $record, $activity, $performedBy, $comment);
            }
        } catch (\Throwable $e) {
            self::logError('ACTIVITY NOTIFICATION ERROR', $e);
        }
    }

    /* the record left a stage, so every pending notification of that stage is completed */
    private static function completePending(Model $record, $stageId, $performedBy): void
    {
        if (!$stageId) {
            return;
        }
        RecordNotification::pending()
            ->where('record_type', $record->getMorphClass())
            ->where('record_id', $record->getKey())
            ->where('stage_id', $stageId)
            ->update([
                'status' => RecordNotification::STATUS_COMPLETED,
                'completed_at' => now(),
                'completed_by' => $performedBy?->id,
            ]);
    }

    /* active users with an email, limited to the given roles (all users when no role is given) */
    private static function findUsers(array $roles): Collection
    {
        $query = User::where('is_active', true)->whereNotNull('email')->with('roles');
        if (!empty($roles)) {
            $query->whereHas('roles', fn ($roleQuery) => $roleQuery->whereIn('name', $roles));
        }
        return $query->get();
    }

    /* action notifications stay pending until the record leaves the stage, information ones are stored as completed */
    private static function deliver(string $kind, User $user, string $role, Model $record, ?Activity $activity, $performedBy, ?string $comment): void
    {
        $details = self::buildDetails($kind, $user, $role, $record, $activity, $performedBy, $comment);
        $isPending = in_array($kind, [self::KIND_CREATED, self::KIND_ACTION], true);
        $notification = RecordNotification::firstOrCreate(
            [
                'user_id' => $user->id,
                'record_type' => $record->getMorphClass(),
                'record_id' => $record->getKey(),
                'stage_id' => $activity ? $activity->toStage->id : $record->stage_id,
                'activity_id' => $activity?->id,
                'status' => $isPending ? RecordNotification::STATUS_PENDING : RecordNotification::STATUS_COMPLETED,
            ],
            [
                'process_id' => $record->getAttributes()['process_id'] ?? null,
                'role_name' => $role,
                'title' => $details['title'],
                'message' => $details['summary'],
                'performed_by' => $performedBy?->id,
                'completed_at' => $isPending ? null : now(),
            ]
        );
        if (!$notification->wasRecentlyCreated) {
            return;
        }

        $send = static function () use ($user, $details, $notification): void {
            try {
                Mail::to($user->email)->send(new ActivityNotification($details));
                $notification->update(['mailed_at' => now()]);
            } catch (\Throwable $e) {
                \Log::error('ACTIVITY MAIL ERROR', ['user_id' => $user->id, 'message' => $e->getMessage()]);
            }
        };

        /*
         * The notification row (in-app notification) is stored synchronously above.
         * The SMTP round-trip is non-critical (failures were always swallowed), so for HTTP
         * requests it runs after the response has been sent (PHP-FPM fastcgi_finish_request),
         * instead of blocking the stage-move API once per recipient. Console / queue contexts
         * send immediately, exactly as before.
         */
        if (app()->runningInConsole()) {
            $send();
        } else {
            app()->terminating($send);
        }
    }

    private static function buildDetails(string $kind, User $user, string $role, Model $record, ?Activity $activity, $performedBy, ?string $comment): array
    {
        $processName = $record->process?->name ?? 'Process Record';
        $recordNumber = self::resolveRecordNumber($record);
        $fromStage = $activity?->fromStage?->name;
        $toStage = $activity ? $activity->toStage->name : ($record->stage?->name ?? '-');
        $actor = $performedBy?->name ?? 'System';
        $subject = "{$recordNumber} ({$processName})";
        $roleNote = "You received this email because you are assigned the role {$role}.";
        [$badge, $title, $heading, $summary, $footerNote] = match ($kind) {
            self::KIND_CREATED => [
                'Action required',
                "New record created: {$recordNumber}",
                "{$recordNumber} was created",
                "{$subject} was created by {$actor} and is waiting at {$toStage}. Please complete it and move it to the next stage.",
                $roleNote,
            ],
            self::KIND_ACTION => [
                'Action required',
                "Action required: {$recordNumber} is now at {$toStage}",
                "{$recordNumber} needs your attention",
                "{$subject} was moved from {$fromStage} to {$toStage} by {$actor}. Your action is required as {$role}.",
                $roleNote,
            ],
            
            self::KIND_UPDATE => [
                'Closed',
                "Closed: {$recordNumber}",
                "{$recordNumber} was closed",
                "{$subject} has been closed by {$actor}. No further action is required from you.",
                $roleNote,
            ],

            default => [
                'Cancelled',
                "Cancelled: {$recordNumber}",
                "{$recordNumber} was cancelled",
                "{$subject} was cancelled by {$actor}.",
                'You received this email because you are a registered user of the system.',
            ],
        };
        return [
            'title' => $title,
            'summary' => $summary,
            'badge' => $badge,
            'heading' => $heading,
            'footerNote' => $footerNote,
            'companyName' => self::COMPANY_NAME,
            'recipientName' => $user->name,
            'roleName' => $role,
            'processName' => $processName,
            'recordNumber' => $recordNumber,
            'activityName' => $activity?->name ?? 'Record created',
            'fromStage' => $fromStage,
            'toStage' => $toStage,
            'performedBy' => $actor,
            'performedAt' => now()->format('d-m-Y H:i'),
            'comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
            'link' => self::buildLink($record, $processName),
        ];
    }

    /* record number from process_data, otherwise the instrument / equipment id, otherwise the id */
    private static function resolveRecordNumber(Model $record): string
    {
        $attributes = $record->getAttributes();
        $processData = $attributes['process_data'] ?? null;
        if (is_string($processData)) {
            $processData = json_decode($processData, true);
        }
        foreach ((array) $processData as $field) {
            if (is_array($field) && ($field['key'] ?? null) === 'recordNumber' && !empty($field['value'])) {
                return (string) $field['value'];
            }
        }
        return (string) ($attributes['instrument_id_no'] ?? $attributes['equipment_id_no'] ?? '#' . $record->getKey());
    }

    /* frontend panel link, left out when FRONTEND_URL is not configured */
    private static function buildLink(Model $record, string $processName): ?string
    {
        $baseUrl = rtrim((string) config('app.frontend_url'), '/');
        return $baseUrl === '' ? null : $baseUrl . '/user/' . Str::slug($processName) . '-panel/' . $record->getKey();
    }

    private static function logError(string $label, \Throwable $e): void
    {
        \Log::error($label, [
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ]);
    }

    /* update stage ID in notification table */
    public static function syncCompletedStage(Model $record, Activity $activity): void
    {
        try {
            $activity->loadMissing(['fromStage', 'toStage']);
            $record->loadMissing('process');

            if (!$activity->toStage) {
                return;
            }

            $number = self::resolveRecordNumber($record);
            $subject = "{$number} (" . ($record->process?->name ?? 'Process Record') . ')';
            $actor = Auth::user()?->name ?? 'System';
            $from = $activity->fromStage?->name;
            $to = $activity->toStage->name;

            [$title, $message] = match (true) {
                $to === 'Closed - Cancelled' => [
                    "Cancelled: {$number}",
                    "{$subject} was cancelled by {$actor}.",
                ],
                $to === 'Closed - Done' => [
                    "Closed: {$number}",
                    "{$subject} has been closed by {$actor}.",
                ],
                $activity->name === 'More Info Required' => [
                    "Sent back: {$number} is now at {$to}",
                    "{$subject} was sent back from {$from} to {$to} by {$actor} for more information.",
                ],
                default => [
                    "Update: {$number} is now at {$to}",
                    "{$subject} was moved from {$from} to {$to} by {$actor}.",
                ],
            };

            $count = RecordNotification::query()
                ->where('record_type', $record->getMorphClass())
                ->where('record_id', $record->getKey())
                ->where('status', RecordNotification::STATUS_COMPLETED)
                ->update([
                    'stage_id' => $activity->toStage->id,
                    'title' => $title,
                    'message' => $message,
                ]);

            \Log::info('NOTIFICATION STAGE SYNC', [
                'record_id' => $record->getKey(),
                'activity_id' => $activity->id,
                'rows_updated' => $count,
            ]);
        } catch (\Throwable $e) {
            self::logError('NOTIFICATION STAGE SYNC ERROR', $e);
        }
    }
}