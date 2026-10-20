<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\Role;
use App\Models\Employee\Employee;
use App\Models\Project\Project;
use App\Models\Project\ProjectMilestone;
use App\Models\Task\Task;
use App\Models\Task\TaskAttachment;
use App\Models\Task\TaskComment;
use App\Models\Task\TaskCustomField;
use App\Models\User;
use App\Services\Project\ProjectMilestoneService;
use App\Services\Task\TaskAttachmentService;
use App\Services\Task\TaskCommentService;
use App\Services\Task\TaskCustomFieldService;
use App\Services\Task\TaskNotifier;
use App\Services\Task\TaskService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\NotificationFake;

/**
 * Collaboration walk-through on top of the project demo data: milestones on
 * the portal and CI projects with tasks linked to them. Each part is added
 * once, so re-running is a no-op and existing demo databases can catch up.
 * Needs ProjectDemoSeeder first.
 */
class CollaborationDemoSeeder extends Seeder
{
    private CarbonImmutable $today;

    public function run(): void
    {
        $portal = Project::where('name', 'Customer self-service portal')->first();
        $ci = Project::where('name', 'CI reliability')->first();
        $manager = User::where('email', 'demo.manager@tmps.test')->first();
        $member = User::where('email', 'demo.member@tmps.test')->first();
        if (! $portal || ! $ci || ! $manager || ! $member) {
            $this->command?->error('Run ProjectDemoSeeder first.');

            return;
        }

        $this->today = CarbonImmutable::today();
        $this->grantFieldAdmins();

        // An earlier demo seeder fakes notifications so no email goes out; the
        // in-app ones made here must be stored for real.
        if (Notification::getFacadeRoot() instanceof NotificationFake) {
            Notification::swap(new ChannelManager(app()));
        }

        DB::transaction(function () use ($portal, $ci, $manager, $member) {
            $this->seedMilestones($portal, $ci, $manager, $member);
            $this->seedComments($portal, $manager, $member);
            $this->seedAttachments($portal, $manager, $member);
            $this->seedCustomFields($portal, $manager);
            $this->seedNotifications($portal, $manager, $member);
        });

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        $this->command?->info('Collaboration demo data ready:');
        $this->command?->line('  "Customer self-service portal" → Milestones tab: one done, one due soon, one later');
        $this->command?->line('  "CI reliability" has a milestone past its target date, so its health shows it');
        $this->command?->line('  "Launch customer self-service portal" → Comments: a thread with @mentions, replies and an edit');
        $this->command?->line('  "Launch customer self-service portal" → Files: a PDF, a spreadsheet and a screenshot');
        $this->command?->line('  Settings → Task Fields: Platform, Customer ticket, Go-live date, Billable (filled in on the portal tasks)');
        $this->command?->line('  Bell (top bar): demo.member@tmps.test has mentions, an assignment and due reminders');
    }

    /**
     * Roles that manage task statuses also manage task custom fields.
     */
    private function grantFieldAdmins(): void
    {
        $fieldPermissions = Permission::where('slug', 'like', 'task-custom-field.%')->pluck('id');
        Role::whereHas('permissions', fn ($query) => $query->where('slug', 'task-status.edit'))->get()
            ->each(function (Role $role) use ($fieldPermissions) {
                $role->permissions()->syncWithoutDetaching($fieldPermissions);
                cache()->forget("role:{$role->id}:permissions");
            });
    }

    private function seedMilestones(Project $portal, Project $ci, User $manager, User $member): void
    {
        if (ProjectMilestone::whereIn('project_id', [$portal->id, $ci->id])->exists()) {
            return;
        }

        $milestones = app(ProjectMilestoneService::class);

        $this->actAs($manager, 26);
        $design = $milestones->storeMilestone($portal, [
            'name' => 'Design sign-off',
            'description' => 'Screens and flows approved by support and sales.',
            'due_date' => $this->day(-18),
        ]);
        $beta = $milestones->storeMilestone($portal, [
            'name' => 'Beta release',
            'description' => 'Invite ten friendly customers to try the portal.',
            'due_date' => $this->day(4),
        ]);
        $launch = $milestones->storeMilestone($portal, [
            'name' => 'Public launch',
            'description' => 'Every customer can log in; the launch is announced.',
            'due_date' => $this->day(14),
        ]);
        $this->actAs($manager, 18);
        $milestones->updateMilestone($portal, $design, ['is_completed' => true]);

        $this->actAs($manager, 12);
        $this->link($portal, $beta, ['Launch customer self-service portal', 'Write the deployment runbook']);
        $this->link($portal, $launch, ['Announce the customer portal launch']);

        $this->actAs($member, 16);
        $green = $milestones->storeMilestone($ci, [
            'name' => 'Pipeline green for a week',
            'due_date' => $this->day(-2),
        ]);
        $this->link($ci, $green, ['Fix flaky checkout test on CI', 'Fix flaky login test on CI']);
    }

    /**
     * A short conversation on the launch task: a question with mentions, replies,
     * an edited answer and a deleted comment that keeps its thread.
     */
    private function seedComments(Project $portal, User $manager, User $member): void
    {
        $task = Task::where('project_id', $portal->id)->where('title', 'Launch customer self-service portal')->whereNull('parent_id')->first();
        if (! $task || TaskComment::where('task_id', $task->id)->exists()) {
            return;
        }

        $comments = app(TaskCommentService::class);
        $person = fn (string $key) => Employee::where('code', 'DEMO-'.strtoupper($key))->value('id');
        $karim = $person('karim');
        $nusrat = $person('nusrat');
        $rahim = $person('rahim');

        $this->actAs($manager, 6);
        $question = $comments->storeComment($task, [
            'body' => "<@{$karim}> is the SSO login ready for the beta group? <@{$nusrat}> please check the invoice PDFs on staging.",
        ]);
        $this->actAs($member, 5);
        $answer = $comments->storeComment($task, [
            'body' => 'SSO works on staging. Waiting for the production client ID from IT.',
            'parent_id' => $question->id,
        ]);
        $this->actAs($member, 5);
        $comments->updateComment($task, $answer, [
            'body' => "SSO works on staging. Waiting for the production client ID from IT — <@{$rahim}> can you chase them?",
        ]);
        $this->actAs($manager, 4);
        $comments->storeComment($task, ['body' => 'Chased. IT will send it on Monday.', 'parent_id' => $question->id]);

        $this->actAs($member, 3);
        $mistake = $comments->storeComment($task, ['body' => 'Wrong task, sorry.']);
        $comments->destroyComment($task, $mistake);

        $this->actAs($manager, 1);
        $comments->storeComment($task, [
            'body' => "Release checklist for the beta is in the runbook: https://wiki.example.com/portal/beta-runbook\nPlease read it before Thursday.",
        ]);
    }

    /**
     * Small real files on the launch task, stored through the service so they
     * download like any upload.
     */
    private function seedAttachments(Project $portal, User $manager, User $member): void
    {
        $task = Task::where('project_id', $portal->id)->where('title', 'Launch customer self-service portal')->whereNull('parent_id')->first();
        if (! $task || TaskAttachment::where('task_id', $task->id)->exists()) {
            return;
        }

        $files = [
            [$manager, 9, 'Beta runbook.pdf', "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 144]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n4 0 obj<</Length 58>>stream\nBT /F1 18 Tf 30 80 Td (Beta runbook - demo file) Tj ET\nendstream endobj\n5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n"],
            [$member, 7, 'Beta customers.csv', "customer,contact,invited\nAcme Retail,ops@acme.example,yes\nNorth Wind,it@northwind.example,yes\nBlue Harbor,support@blueharbor.example,no\n"],
            [$member, 2, 'Login screen.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==')],
        ];

        $attachments = app(TaskAttachmentService::class);
        foreach ($files as [$user, $daysAgo, $name, $content]) {
            $path = tempnam(sys_get_temp_dir(), 'demo');
            file_put_contents($path, $content);
            $this->actAs($user, $daysAgo);
            $attachments->storeAttachment($task, new UploadedFile($path, $name, null, null, true));
            @unlink($path);
        }
    }

    /**
     * Fields for every company and for the demo company, filled in on the
     * portal project's tasks. An inactive field keeps its old value.
     */
    private function seedCustomFields(Project $portal, User $manager): void
    {
        if (TaskCustomField::withoutGlobalScopes()->where('name', 'Platform')->exists()) {
            return;
        }

        $this->actAs($manager, 10);
        $create = fn (array $attributes) => TaskCustomField::withoutGlobalScopes()->create([...$attributes, 'is_active' => true]);
        $platform = $create(['name' => 'Platform', 'type' => TaskCustomField::TYPE_SELECT, 'options' => ['Web', 'Mobile', 'API', 'Internal'], 'help_text' => 'Where the work ships.', 'display_order' => 1]);
        $ticket = $create(['name' => 'Customer ticket', 'type' => TaskCustomField::TYPE_TEXT, 'help_text' => 'Support ticket that asked for this, e.g. SUP-1042.', 'display_order' => 2, 'company_id' => $portal->company_id]);
        $goLive = $create(['name' => 'Go-live date', 'type' => TaskCustomField::TYPE_DATE, 'display_order' => 3, 'company_id' => $portal->company_id]);
        $billable = $create(['name' => 'Billable', 'type' => TaskCustomField::TYPE_CHECKBOX, 'display_order' => 4]);
        $legacy = $create(['name' => 'Legacy cost centre', 'type' => TaskCustomField::TYPE_TEXT, 'display_order' => 5]);

        $fields = app(TaskCustomFieldService::class);
        $task = fn (string $title) => Task::where('project_id', $portal->id)->where('title', $title)->whereNull('parent_id')->first();
        $values = [
            'Launch customer self-service portal' => [$platform->id => 'Web', $ticket->id => 'SUP-1042', $goLive->id => $this->day(14), $billable->id => true, $legacy->id => 'CC-OLD-17'],
            'Write the deployment runbook' => [$platform->id => 'Internal', $billable->id => false],
            'Announce the customer portal launch' => [$platform->id => 'Web', $goLive->id => $this->day(14)],
        ];
        foreach ($values as $title => $fieldValues) {
            if ($target = $task($title)) {
                $fields->updateTaskValues($target, $fieldValues);
            }
        }

        // Retired later: tasks keep the value, new tasks no longer show the field.
        $legacy->update(['is_active' => false]);
    }

    /**
     * Bell notifications for the demo member, made by real actions: a new
     * assignment, a mention and the due reminders job. Earlier demo steps
     * already notify people when they run through the services.
     */
    private function seedNotifications(Project $portal, User $manager, User $member): void
    {
        if (Task::where('project_id', $portal->id)->where('title', 'Review the beta feedback form')->exists()) {
            return;
        }

        $runbook = Task::where('project_id', $portal->id)->where('title', 'Write the deployment runbook')->whereNull('parent_id')->first();
        if ($runbook) {
            $this->actAs($manager, 1);
            app(TaskCommentService::class)->storeComment($runbook, [
                'body' => "<@{$member->employee_id}> can you add the rollback steps before the beta?",
            ]);
        }

        // Right now, so the newest notice is not dated later today.
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
        auth('api')->setUser($manager);
        app(TaskService::class)->storeTask([
            'title' => 'Review the beta feedback form',
            'project_id' => $portal->id,
            'assignee_id' => $member->employee_id,
            'priority' => Task::PRIORITY_HIGH,
            'due_date' => $this->day(1),
        ]);

        auth('api')->forgetUser();
        app(TaskNotifier::class)->sendDueReminders();
    }

    /**
     * Put the named top-level tasks of the project, and their subtasks, on the milestone.
     *
     * @param  array<int, string>  $titles
     */
    private function link(Project $project, ProjectMilestone $milestone, array $titles): void
    {
        $tasks = app(TaskService::class);
        foreach ($titles as $title) {
            $task = Task::where('project_id', $project->id)->where('title', $title)->whereNull('parent_id')->first();
            if (! $task) {
                continue;
            }

            $task->isArchived()
                ? $task->forceFill(['milestone_id' => $milestone->id])->saveQuietly()
                : $tasks->applyChanges($task, ['milestone_id' => $milestone->id]);
            // IDs are read first: MySQL cannot update tasks from a subquery on tasks.
            $childIds = Task::where('parent_id', $task->id)->pluck('id');
            Task::whereIn('id', $childIds)->update(['milestone_id' => $milestone->id]);
        }
    }

    private function actAs(User $user, int $daysAgo): void
    {
        auth('api')->setUser($user);
        $moment = $this->today->subDays($daysAgo)->setTime(10 + ($daysAgo % 7), 15 + ($daysAgo % 40));
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function day(int $offset): string
    {
        return $this->today->addDays($offset)->toDateString();
    }
}
