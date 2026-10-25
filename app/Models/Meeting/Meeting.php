<?php

namespace App\Models\Meeting;

use App\Models\Employee\Employee;
use App\Models\Organization\Company;
use App\Models\Project\Project;
use App\Models\User;
use App\Observers\MeetingObserver;
use App\Traits\TracksUserActions;
use Database\Factories\Meeting\MeetingFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[ObservedBy([MeetingObserver::class])]
class Meeting extends Model
{
    /** @use HasFactory<MeetingFactory> */
    use HasFactory, TracksUserActions;

    public const TYPES = [
        'meeting' => 'Meeting',
        'ceremony' => 'Ceremony',
        'one_on_one' => '1:1',
        'review' => 'Review',
        'workshop' => 'Workshop',
        'all_hands' => 'All-hands',
        'external' => 'External',
    ];

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_PARTICIPANTS = 'participants';

    public const VISIBILITY_CONFIDENTIAL = 'confidential';

    public const VISIBILITIES = [
        self::VISIBILITY_PUBLIC => 'Everyone in the company',
        self::VISIBILITY_PARTICIPANTS => 'Participants and meeting admins',
        self::VISIBILITY_CONFIDENTIAL => 'Participants only',
    ];

    public const STATUS_SCHEDULED = 'scheduled';

    /**
     * Waiting for people to accept; no calendar event or video call yet.
     */
    public const STATUS_REQUESTED = 'requested';

    /**
     * Confirms itself when the only other person accepts.
     */
    public const CONFIRM_AUTO = 'auto';

    /**
     * The organizer confirms once people have answered.
     */
    public const CONFIRM_ORGANIZER = 'organizer';

    public const STATUS_CANCELLED = 'cancelled';

    /**
     * Where the meeting's Zoom or Google Meet call stands.
     */
    public const CONFERENCE_PENDING = 'pending';

    public const CONFERENCE_READY = 'ready';

    public const CONFERENCE_FAILED = 'failed';

    /**
     * Where the meeting's Google Calendar event stands.
     */
    public const CALENDAR_PENDING = 'pending';

    public const CALENDAR_SYNCED = 'synced';

    public const CALENDAR_FAILED = 'failed';

    /**
     * Fields that make up an occurrence, copied from and to a series template.
     */
    public const TEMPLATE_FIELDS = ['title', 'type', 'purpose', 'objectives', 'pre_reading', 'organizer_id', 'chair_id', 'project_id', 'location', 'online_url', 'conference_provider', 'visibility'];

    protected $guarded = ['id'];

    /**
     * What the current user may do with this meeting, computed for responses only.
     *
     * @var array<string, bool>|null
     */
    public ?array $abilities = null;

    /**
     * Converted tasks the current user may open; others show only their code.
     *
     * @var array<int, int>|null
     */
    public ?array $visibleTaskIds = null;

    /**
     * Readiness worked out from the preparation rules, computed for the detail response only.
     *
     * @var array<string, mixed>|null
     */
    public ?array $readiness = null;

    /**
     * Unresolved action items of the previous occurrence not yet carried here,
     * computed for people who run the meeting.
     */
    public ?int $carryForwardCount = null;

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'series_id' => 'integer',
            'organizer_id' => 'integer',
            'chair_id' => 'integer',
            'project_id' => 'integer',
            'occurrence_date' => 'date',
            'is_exception' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'requested_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'request_answered_at' => 'datetime',
            'request_reminded_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
            'conference_host_url' => 'encrypted',
            'conference_passcode' => 'encrypted',
            'conference_synced_at' => 'datetime',
            'calendar_synced_at' => 'datetime',
            'lock_version' => 'integer',
            'agenda_version' => 'integer',
        ];
    }

    public static function codeFor(int $id): string
    {
        return 'MTG-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withoutGlobalScopes();
    }

    public function series(): BelongsTo
    {
        return $this->belongsTo(MeetingSeries::class, 'series_id');
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'organizer_id')->withoutGlobalScopes(['company', 'branch']);
    }

    public function chair(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'chair_id')->withoutGlobalScopes(['company', 'branch']);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function agendaItems(): HasMany
    {
        return $this->hasMany(MeetingAgendaItem::class)->orderBy('position');
    }

    public function actionItems(): HasMany
    {
        return $this->hasMany(MeetingActionItem::class)->orderBy('id');
    }

    public function preparationItems(): HasMany
    {
        return $this->hasMany(MeetingPreparationItem::class)->orderBy('position')->orderBy('id');
    }

    public function agendaVersions(): HasMany
    {
        return $this->hasMany(MeetingAgendaVersion::class);
    }

    public function minutes(): HasOne
    {
        return $this->hasOne(MeetingMinutes::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(MeetingFeedback::class);
    }

    public function decisions(): HasMany
    {
        return $this->hasMany(MeetingDecision::class)->orderBy('id');
    }

    public function risks(): HasMany
    {
        return $this->hasMany(MeetingRisk::class)->orderBy('id');
    }

    /**
     * Minutes are editable while they are a draft, which they are until first submitted.
     */
    public function minutesStatus(): string
    {
        $minutes = $this->relationLoaded('minutes') ? $this->minutes : $this->minutes()->first();

        return $minutes?->status ?? MeetingMinutes::STATUS_DRAFT;
    }

    public function activities(): HasMany
    {
        return $this->hasMany(MeetingActivity::class);
    }

    public function isRequested(): bool
    {
        return $this->status === self::STATUS_REQUESTED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Every live meeting goes in its people's calendars, except Google Meet
     * calls, which are calendar events already.
     */
    public function needsCalendarEvent(): bool
    {
        return ! $this->isCancelled() && ! $this->isRequested() && $this->conference_provider !== 'google_meet';
    }

    public function hasStarted(): bool
    {
        return $this->starts_at->lte(now());
    }

    /**
     * The person who may start the call as its host: organizer, chair or creator.
     */
    public function isHostedBy(User $user): bool
    {
        return $this->created_by === $user->id
            || ($user->employee_id && in_array($user->employee_id, [$this->organizer_id, $this->chair_id], true));
    }

    public function durationMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    /**
     * The organizer, chair, creator and every participant.
     */
    public function involves(User $user): bool
    {
        if ($this->created_by === $user->id) {
            return true;
        }

        $employeeId = $user->employee_id;
        if (! $employeeId) {
            return false;
        }

        return $this->organizer_id === $employeeId
            || $this->chair_id === $employeeId
            || $this->participants()->where('employee_id', $employeeId)->exists();
    }

    /**
     * Organizer, chair and creator run the meeting; meeting admins may too,
     * except for confidential meetings.
     */
    public function isManageableBy(User $user): bool
    {
        $employeeId = $user->employee_id;
        if ($this->created_by === $user->id || ($employeeId && in_array($employeeId, [$this->organizer_id, $this->chair_id], true))) {
            return true;
        }

        return $this->visibility !== self::VISIBILITY_CONFIDENTIAL
            && $user->check('all.meeting.access')
            && self::companyInScope($this->company_id, $user);
    }

    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->accessible()
            ->where($this->qualifyColumn($field ?? $this->getRouteKeyName()), $value)
            ->firstOrFail();
    }

    /**
     * People involved always see a meeting. Public meetings are open to the
     * company, participant-only ones also to meeting admins, and confidential
     * ones to nobody else.
     */
    public function scopeAccessible(Builder $query, ?User $user = null): void
    {
        $user = $user ?? auth('api')->user();
        $employeeId = $user->employee_id;
        $companyIds = $user->check('all.company.access') ? null : (getMyCompanyIds($user->id) ?: [0]);
        $inCompany = fn (Builder $q) => $companyIds === null ? $q : $q->whereIn('meetings.company_id', $companyIds);

        $query->where(function (Builder $q) use ($user, $employeeId, $inCompany) {
            $q->where('meetings.created_by', $user->id);

            if ($employeeId) {
                $q->orWhere('meetings.organizer_id', $employeeId)
                    ->orWhere('meetings.chair_id', $employeeId)
                    ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('meeting_participants')
                        ->whereColumn('meeting_participants.meeting_id', 'meetings.id')
                        ->where('meeting_participants.employee_id', $employeeId));
            }

            $q->orWhere(fn (Builder $public) => $inCompany($public->where('meetings.visibility', self::VISIBILITY_PUBLIC)));

            if ($user->check('all.meeting.access')) {
                $q->orWhere(fn (Builder $admin) => $inCompany($admin->where('meetings.visibility', self::VISIBILITY_PARTICIPANTS)));
            }
        });
    }

    public function scopeDataFilter(Builder $query, array $data): void
    {
        if (! empty($data['search_data'])) {
            $query->where(fn (Builder $q) => $q->where('meetings.title', 'like', '%'.$data['search_data'].'%')
                ->orWhere('meetings.code', 'like', '%'.$data['search_data'].'%'));
        }

        if (! empty($data['from'])) {
            $query->where('meetings.ends_at', '>', $data['from']);
        }
        if (! empty($data['to'])) {
            $query->where('meetings.starts_at', '<', $data['to']);
        }

        foreach (['type', 'project_id', 'status', 'series_id'] as $column) {
            if (! empty($data[$column])) {
                $query->whereIn("meetings.{$column}", (array) $data[$column]);
            }
        }

        $employeeId = auth('api')->user()?->employee_id ?? 0;
        match ($data['involvement'] ?? null) {
            'organizing' => $query->where(fn (Builder $q) => $q->where('meetings.organizer_id', $employeeId)->orWhere('meetings.chair_id', $employeeId)),
            'invited' => $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from('meeting_participants')
                ->whereColumn('meeting_participants.meeting_id', 'meetings.id')
                ->where('meeting_participants.employee_id', $employeeId)),
            'mine' => $query->where(fn (Builder $q) => $q->where('meetings.organizer_id', $employeeId)
                ->orWhere('meetings.chair_id', $employeeId)
                ->orWhereExists(fn ($sub) => $sub->selectRaw('1')->from('meeting_participants')
                    ->whereColumn('meeting_participants.meeting_id', 'meetings.id')
                    ->where('meeting_participants.employee_id', $employeeId))),
            default => null,
        };

        // Cancelled meetings stay out of lists unless asked for.
        if (empty($data['status']) && empty($data['with_cancelled'])) {
            $query->where('meetings.status', '!=', self::STATUS_CANCELLED);
        }
    }

    public static function companyInScope(int $companyId, User $user): bool
    {
        return $user->check('all.company.access') || in_array($companyId, getMyCompanyIds($user->id));
    }
}
