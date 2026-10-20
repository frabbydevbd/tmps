<?php

namespace Database\Factories\Meeting;

use App\Models\Employee\Employee;
use App\Models\Meeting\Meeting;
use App\Models\Organization\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meeting>
 */
class MeetingFactory extends Factory
{
    /**
     * The name of the corresponding model.
     *
     * @var string
     */
    protected $model = Meeting::class;

    /**
     * Define the model's default state: a one-hour meeting tomorrow at 10:00 UTC.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->addDay()->setTime(10, 0);

        return [
            'title' => ucfirst($this->faker->words(3, true)),
            'type' => 'meeting',
            'company_id' => Company::factory(),
            'organizer_id' => fn (array $attributes) => Employee::factory()->create(['company_id' => $attributes['company_id']])->id,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHour(),
            'timezone' => 'UTC',
            'visibility' => Meeting::VISIBILITY_PARTICIPANTS,
            'status' => Meeting::STATUS_SCHEDULED,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Meeting $meeting) {
            if (! $meeting->code) {
                $meeting->forceFill(['code' => Meeting::codeFor($meeting->id)])->saveQuietly();
            }
            $meeting->participants()->firstOrCreate(['employee_id' => $meeting->organizer_id], ['is_required' => true, 'rsvp' => 'accepted']);
        });
    }

    /**
     * Attribute the meeting to a creator other than the authenticated user.
     */
    public function createdBy(User $user): static
    {
        return $this->afterCreating(function (Meeting $meeting) use ($user) {
            $meeting->forceFill(['created_by' => $user->id])->saveQuietly();
        });
    }

    /**
     * @param  array<int, int>  $employeeIds
     */
    public function withParticipants(array $employeeIds): static
    {
        return $this->afterCreating(function (Meeting $meeting) use ($employeeIds) {
            foreach ($employeeIds as $employeeId) {
                $meeting->participants()->firstOrCreate(['employee_id' => $employeeId], ['is_required' => true]);
            }
        });
    }

    public function at(string $startsAt, int $minutes = 60): static
    {
        return $this->state(fn () => ['starts_at' => $startsAt, 'ends_at' => now()->parse($startsAt)->addMinutes($minutes)]);
    }

    public function visibility(string $visibility): static
    {
        return $this->state(fn () => ['visibility' => $visibility]);
    }
}
