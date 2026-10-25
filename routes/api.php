<?php

use App\Http\Controllers\v1\Authentication\AuthController;
use App\Http\Controllers\v1\Authentication\LoginLogController;
use App\Http\Controllers\v1\Authentication\TwoFactorAuthController;
use App\Http\Controllers\v1\Authorization\RoleManageController;
use App\Http\Controllers\v1\Configaration\GenderController;
use App\Http\Controllers\v1\Employee\Employee\EmployeeController;
use App\Http\Controllers\v1\Insight\InsightController;
use App\Http\Controllers\v1\Meeting\MeetingActionItemController;
use App\Http\Controllers\v1\Meeting\MeetingController;
use App\Http\Controllers\v1\Meeting\MeetingFollowUpController;
use App\Http\Controllers\v1\Meeting\MeetingMinutesController;
use App\Http\Controllers\v1\Meeting\MeetingOutcomeController;
use App\Http\Controllers\v1\Meeting\MeetingPreparationController;
use App\Http\Controllers\v1\Meeting\MeetingRequestController;
use App\Http\Controllers\v1\MyWork\MyWorkController;
use App\Http\Controllers\v1\Notification\NotificationController;
use App\Http\Controllers\v1\Organization\BranchController;
use App\Http\Controllers\v1\Organization\CompanyController;
use App\Http\Controllers\v1\Organization\DepartmentController;
use App\Http\Controllers\v1\Organization\DesignationController;
use App\Http\Controllers\v1\Organization\TeamController;
use App\Http\Controllers\v1\Project\ProjectBudgetController;
use App\Http\Controllers\v1\Project\ProjectController;
use App\Http\Controllers\v1\Project\ProjectDeliverableController;
use App\Http\Controllers\v1\Project\ProjectDependencyController;
use App\Http\Controllers\v1\Project\ProjectMilestoneController;
use App\Http\Controllers\v1\Project\ProjectPortfolioController;
use App\Http\Controllers\v1\Project\ProjectTemplateController;
use App\Http\Controllers\v1\Report\ReportController;
use App\Http\Controllers\v1\Report\ReportScheduleController;
use App\Http\Controllers\v1\Setting\IntegrationSettingController;
use App\Http\Controllers\v1\Task\TaskAttachmentController;
use App\Http\Controllers\v1\Task\TaskChecklistController;
use App\Http\Controllers\v1\Task\TaskCommentController;
use App\Http\Controllers\v1\Task\TaskController;
use App\Http\Controllers\v1\Task\TaskCustomFieldController;
use App\Http\Controllers\v1\Task\TaskDependencyController;
use App\Http\Controllers\v1\Task\TaskRecurrenceController;
use App\Http\Controllers\v1\Task\TaskSavedViewController;
use App\Http\Controllers\v1\Task\TaskStatusController;
use App\Http\Controllers\v1\Task\TaskTemplateController;
use App\Http\Controllers\v1\TimeTracking\TimeEntryController;
use App\Http\Controllers\v1\TimeTracking\TimerController;
use App\Http\Controllers\v1\TimeTracking\TimesheetController;
use App\Http\Controllers\v1\Workload\EmployeeCapacityController;
use App\Http\Controllers\v1\Workload\WorkloadController;
use App\Services\Report\ReportService;
use Illuminate\Support\Facades\Route;

Route::post('/login-sso', [AuthController::class, 'loginWithSSO']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('check', [AuthController::class, 'check']);
Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
Route::post('/reset-password', [AuthController::class, 'resetPassword']);
Route::post('/login/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])
    ->middleware('throttle:6,1')
    ->name('login.two-factor-challenge');

Route::middleware(['auth:api', 'admin'])->group(function () {
    Route::get('permissions', [AuthController::class, 'permissions']);
    // Every user reads and clears only their own notifications.
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('notification.index');
        Route::get('unread-count', [NotificationController::class, 'unreadCount'])->name('notification.unread-count');
        Route::post('read-all', [NotificationController::class, 'markAllRead'])->name('notification.read-all');
        Route::get('preferences', [NotificationController::class, 'preferences'])->name('notification.preferences');
        Route::put('preferences', [NotificationController::class, 'updatePreferences'])->name('notification.preferences.update');
        Route::post('{notification}/read', [NotificationController::class, 'markRead'])->whereUuid('notification')->name('notification.read');
    });
    Route::post('logout', [AuthController::class, 'logout']);

    Route::post('account/login-logs', [LoginLogController::class, 'index'])->name('login-log.index');
    Route::post('account/login-logs/{loginLog}/logout', [LoginLogController::class, 'logout'])->name('login-log.logout');
    Route::post('account/change-password', [AuthController::class, 'changePassword'])->name('account.change-password');

    Route::prefix('account/two-factor')->group(function () {
        Route::get('/', [TwoFactorAuthController::class, 'status'])->name('two-factor.status');
        Route::post('generate-secret', [TwoFactorAuthController::class, 'generateSecret'])->name('two-factor.generate-secret');
        Route::post('enable', [TwoFactorAuthController::class, 'enable'])->name('two-factor.enable');
        Route::post('disable', [TwoFactorAuthController::class, 'disable'])->name('two-factor.disable');
        Route::post('recovery-codes', [TwoFactorAuthController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes');
    });

    Route::apiResource('role', RoleManageController::class)->middleware('permission:role');
    Route::get('roles/active', [RoleManageController::class, 'activeRoles'])->name('role.active');
    Route::get('/all-permissions', [RoleManageController::class, 'groupWisePermissions'])->name('role.all.permission');

    Route::prefix('organization')->group(function () {
        Route::apiResource('company', CompanyController::class)->middleware('permission:company');
        Route::get('active/companies', [CompanyController::class, 'getActiveCompany'])->name('company.active');

        Route::apiResource('branch', BranchController::class)->middleware('permission:branch');
        Route::get('active/branches', [BranchController::class, 'getActiveBranch'])->name('branch.active');
        Route::get('company/{company}/branches', [BranchController::class, 'getBranchesByCompany'])->name('branch.by-company');

        Route::apiResource('department', DepartmentController::class)->middleware('permission:department');
        Route::get('active/departments', [DepartmentController::class, 'getActiveDepartment'])->name('department.active');

        Route::apiResource('team', TeamController::class)->middleware('permission:team');
        Route::get('active/teams', [TeamController::class, 'getActiveTeam'])->name('team.active');

        Route::apiResource('designation', DesignationController::class)->middleware('permission:designation');
        Route::get('active/designations', [DesignationController::class, 'getActiveDesignation'])->name('designation.active');
    });

    Route::prefix('employee')->group(function () {
        Route::apiResource('employee', EmployeeController::class)->only(['index', 'store', 'show'])->middleware('permission:employee');

        Route::prefix('employee/{employee}')->middleware('employee.access')->group(function () {
            Route::put('/', [EmployeeController::class, 'update'])->middleware('permission:employee')->name('employee.update');
        });
    });

    Route::prefix('configuration')->group(function () {
        Route::apiResource('gender', GenderController::class)->middleware('permission:gender');
        Route::get('active/genders', [GenderController::class, 'getActiveGender'])->name('gender.active');
        Route::post('gender/rearrange', [GenderController::class, 'rearrange'])->middleware('permission:gender')->name('gender.rearrange');
    });

    Route::prefix('project')->group(function () {
        Route::get('active/projects', [ProjectController::class, 'getActiveProject'])->middleware('permission:task.access')->name('project.active');
        Route::get('active/milestones', [ProjectMilestoneController::class, 'getActiveMilestone'])->middleware('permission:task.access')->name('project.milestone.active');
        Route::get('portfolio', [ProjectPortfolioController::class, 'index'])->middleware('permission:project.access')->name('project.portfolio');
        Route::get('active/project-templates', [ProjectTemplateController::class, 'getActiveTemplate'])->middleware('permission:project.create')->name('project-template.active');
        Route::post('project/from-template', [ProjectTemplateController::class, 'createProject'])->middleware('permission:project.create')->name('project.from-template');
        Route::apiResource('project-template', ProjectTemplateController::class)->only(['index', 'update', 'destroy'])
            ->parameters(['project-template' => 'projectTemplate'])->middleware('permission:project-template');
        Route::apiResource('project', ProjectController::class)->middleware('permission:project');
        Route::prefix('project/{project}')->group(function () {
            Route::post('restore', [ProjectController::class, 'restore'])->middleware('permission:project.destroy')->name('project.restore');
            Route::post('status', [ProjectController::class, 'status'])->middleware('permission:project.edit')->name('project.status');
            Route::get('activities', [ProjectController::class, 'activities'])->middleware('permission:project.access')->name('project.activities');
            Route::get('summary', [InsightController::class, 'projectSummary'])->middleware('permission:project.access')->name('project.summary');
            Route::post('duplicate', [ProjectTemplateController::class, 'duplicate'])->middleware('permission:project.create')->name('project.duplicate');
            Route::post('save-as-template', [ProjectTemplateController::class, 'saveFromProject'])->middleware('permission:project-template.create')->name('project.save-as-template');
            Route::get('milestones', [ProjectMilestoneController::class, 'index'])->middleware('permission:project.access')->name('project.milestone.index');
            Route::get('dependencies', [ProjectDependencyController::class, 'index'])->middleware('permission:project.access')->name('project.dependency.index');
            Route::post('dependencies', [ProjectDependencyController::class, 'store'])->middleware('permission:project.edit')->name('project.dependency.store');
            Route::delete('dependencies/{dependsOn}', [ProjectDependencyController::class, 'destroy'])->middleware('permission:project.edit')->whereNumber('dependsOn')->name('project.dependency.destroy');
            Route::get('budget', [ProjectBudgetController::class, 'show'])->middleware('permission:project-budget.access')->name('project.budget.show');
            Route::middleware('permission:project-budget.edit')->scopeBindings()->group(function () {
                Route::put('budget', [ProjectBudgetController::class, 'update'])->name('project.budget.update');
                Route::post('costs', [ProjectBudgetController::class, 'storeCost'])->name('project.cost.store');
                Route::put('costs/{cost}', [ProjectBudgetController::class, 'updateCost'])->name('project.cost.update');
                Route::delete('costs/{cost}', [ProjectBudgetController::class, 'destroyCost'])->name('project.cost.destroy');
            });
            Route::middleware('permission:project.access')->scopeBindings()->group(function () {
                Route::get('deliverables', [ProjectDeliverableController::class, 'index'])->name('project.deliverable.index');
                // Owners move their own deliverables; the service checks who may make each move.
                Route::post('deliverables/{deliverable}/status', [ProjectDeliverableController::class, 'status'])->name('project.deliverable.status');
            });
            Route::middleware('permission:project.edit')->scopeBindings()->group(function () {
                Route::post('milestones', [ProjectMilestoneController::class, 'store'])->name('project.milestone.store');
                Route::put('milestones/{milestone}', [ProjectMilestoneController::class, 'update'])->name('project.milestone.update');
                Route::delete('milestones/{milestone}', [ProjectMilestoneController::class, 'destroy'])->name('project.milestone.destroy');
                Route::post('deliverables', [ProjectDeliverableController::class, 'store'])->name('project.deliverable.store');
                Route::put('deliverables/{deliverable}', [ProjectDeliverableController::class, 'update'])->name('project.deliverable.update');
                Route::delete('deliverables/{deliverable}', [ProjectDeliverableController::class, 'destroy'])->name('project.deliverable.destroy');
            });
        });
    });

    Route::prefix('task')->group(function () {
        Route::apiResource('task-status', TaskStatusController::class)->middleware('permission:task-status');
        Route::get('active/task-statuses', [TaskStatusController::class, 'getActiveTaskStatus'])->middleware('permission:task.access')->name('task-status.active');

        Route::apiResource('task-template', TaskTemplateController::class)->middleware('permission:task-template');
        Route::get('active/task-templates', [TaskTemplateController::class, 'getActiveTaskTemplate'])->middleware('permission:task.create')->name('task-template.active');
        Route::apiResource('task-custom-field', TaskCustomFieldController::class)->middleware('permission:task-custom-field');
        Route::get('active/task-custom-fields', [TaskCustomFieldController::class, 'getActiveTaskCustomField'])->middleware('permission:task.access')->name('task-custom-field.active');
        Route::get('task-template/{taskTemplate}/draft', [TaskTemplateController::class, 'draft'])->middleware('permission:task.create')->name('task-template.draft');

        Route::get('summary', [TaskController::class, 'summary'])->middleware('permission:task.access')->name('task.summary');
        Route::get('saved-view/audiences', [TaskSavedViewController::class, 'audiences'])->middleware('permission:task.access')->name('task-saved-view.audiences');
        Route::apiResource('saved-view', TaskSavedViewController::class)->only(['index', 'store', 'update', 'destroy'])
            ->parameters(['saved-view' => 'savedView'])->middleware('permission:task.access')->names('task-saved-view');
        Route::get('board', [TaskController::class, 'board'])->middleware('permission:task.access')->name('task.board');
        Route::get('timeline', [TaskController::class, 'timeline'])->middleware('permission:task.access')->name('task.timeline');
        Route::get('interpret', [InsightController::class, 'interpret'])->middleware('permission:task.access')->name('task.interpret');
        Route::get('active/tags', [TaskController::class, 'getActiveTag'])->middleware('permission:task.access')->name('task-tag.active');
        Route::get('active/tasks', [TaskController::class, 'getActiveTask'])->middleware('permission:task.access')->name('task.active');
        Route::get('create-context', [TaskController::class, 'createContext'])->middleware('permission:task.access')->name('task.create-context');
        Route::get('assignable-employees', [TaskController::class, 'assignableEmployees'])->middleware('permission:task.access')->name('task.assignable-employees');

        Route::post('bulk', [TaskController::class, 'bulk'])->middleware('permission:task.edit')->name('task.bulk');
        Route::apiResource('task', TaskController::class)->middleware('permission:task');
        Route::prefix('task/{task}')->group(function () {
            Route::get('schedule-suggestion', [InsightController::class, 'scheduleSuggestion'])->middleware('permission:task.access')->name('task.schedule-suggestion');
            Route::post('subtasks', [TaskController::class, 'storeSubtask'])->middleware('permission:task.access')->name('task.subtask.store');
            Route::post('duplicate', [TaskController::class, 'duplicate'])->middleware('permission:task.create')->name('task.duplicate');
            Route::post('restore', [TaskController::class, 'restore'])->middleware('permission:task.destroy')->name('task.restore');
            Route::post('transition', [TaskController::class, 'transition'])->middleware('permission:task.edit')->name('task.transition');
            Route::post('review', [TaskController::class, 'review'])->middleware('permission:task.access')->name('task.review');
            Route::post('follow', [TaskController::class, 'follow'])->middleware('permission:task.access')->name('task.follow');
            Route::delete('follow', [TaskController::class, 'unfollow'])->middleware('permission:task.access')->name('task.unfollow');
            Route::get('activities', [TaskController::class, 'activities'])->middleware('permission:task.access')->name('task.activities');
            Route::middleware('permission:task.access')->scopeBindings()->group(function () {
                Route::get('comments', [TaskCommentController::class, 'index'])->name('task.comment.index');
                Route::post('comments', [TaskCommentController::class, 'store'])->name('task.comment.store');
                Route::put('comments/{comment}', [TaskCommentController::class, 'update'])->name('task.comment.update');
                Route::delete('comments/{comment}', [TaskCommentController::class, 'destroy'])->name('task.comment.destroy');
                Route::get('attachments', [TaskAttachmentController::class, 'index'])->name('task.attachment.index');
                Route::post('attachments', [TaskAttachmentController::class, 'store'])->middleware('throttle:30,1')->name('task.attachment.store');
                Route::get('attachments/{attachment}/download', [TaskAttachmentController::class, 'download'])->name('task.attachment.download');
                Route::delete('attachments/{attachment}', [TaskAttachmentController::class, 'destroy'])->name('task.attachment.destroy');
            });
            Route::post('recurrence/preview', [TaskRecurrenceController::class, 'preview'])->middleware('permission:task.access')->name('task.recurrence.preview');
            Route::put('recurrence', [TaskRecurrenceController::class, 'update'])->middleware('permission:task.edit')->name('task.recurrence.update');
            Route::delete('recurrence', [TaskRecurrenceController::class, 'destroy'])->middleware('permission:task.edit')->name('task.recurrence.destroy');
            Route::post('save-as-template', [TaskTemplateController::class, 'saveFromTask'])->middleware('permission:task-template.create')->name('task.save-as-template');

            Route::middleware('permission:task.edit')->group(function () {
                Route::post('checklist', [TaskChecklistController::class, 'store'])->name('task.checklist.store');
                Route::post('checklist/reorder', [TaskChecklistController::class, 'reorder'])->name('task.checklist.reorder');
                Route::put('checklist/{checklistItem}', [TaskChecklistController::class, 'update'])->name('task.checklist.update');
                Route::delete('checklist/{checklistItem}', [TaskChecklistController::class, 'destroy'])->name('task.checklist.destroy');

                Route::put('custom-fields', [TaskCustomFieldController::class, 'updateValues'])->name('task.custom-field.update');
                Route::post('dependencies', [TaskDependencyController::class, 'store'])->name('task.dependency.store');
                Route::delete('dependencies/{dependsOn}', [TaskDependencyController::class, 'destroy'])->whereNumber('dependsOn')->name('task.dependency.destroy');
            });
        });
    });

    // Rules-based risks over work the user can see; responses check who manages each subject.
    Route::prefix('insights')->middleware('permission:task.access')->group(function () {
        Route::get('risks', [InsightController::class, 'risks'])->name('insight.risks');
        Route::post('risks/respond', [InsightController::class, 'respondToRisk'])->name('insight.risks.respond');
        Route::get('risks/history', [InsightController::class, 'riskHistory'])->name('insight.risks.history');
    });

    Route::prefix('workload')->group(function () {
        Route::get('workload', [WorkloadController::class, 'index'])->middleware('permission:workload.access')->name('workload.index');
        Route::get('recommendations', [InsightController::class, 'workloadRecommendations'])->middleware('permission:workload.access')->name('workload.recommendations');
        Route::get('employee/{employee}/capacity', [EmployeeCapacityController::class, 'index'])->middleware('permission:workload.access')->name('employee-capacity.index');
        Route::post('employee/{employee}/capacity', [EmployeeCapacityController::class, 'store'])->middleware('permission:workload.edit')->name('employee-capacity.store');
        Route::put('capacity/{capacity}', [EmployeeCapacityController::class, 'update'])->middleware('permission:workload.edit')->name('employee-capacity.update');
        Route::delete('capacity/{capacity}', [EmployeeCapacityController::class, 'destroy'])->middleware('permission:workload.edit')->name('employee-capacity.destroy');
    });

    Route::prefix('my-work')->middleware('permission:task.access')->group(function () {
        Route::get('overview', [MyWorkController::class, 'overview'])->name('my-work.overview');
        Route::get('tasks', [MyWorkController::class, 'tasks'])->name('my-work.tasks');
        Route::get('timesheet', [MyWorkController::class, 'timesheet'])->name('my-work.timesheet');
        Route::get('history', [MyWorkController::class, 'history'])->name('my-work.history');
        Route::get('meetings', [MyWorkController::class, 'meetings'])->middleware('permission:meeting.access')->name('my-work.meetings');
    });

    Route::prefix('reports')->middleware('permission:report.access')->group(function () {
        Route::apiResource('schedules', ReportScheduleController::class)->except('show')
            ->parameters(['schedules' => 'schedule'])->names('report-schedule');
        Route::post('schedules/{schedule}/send', [ReportScheduleController::class, 'send'])->name('report-schedule.send');
        Route::get('{report}', [ReportController::class, 'show'])->whereIn('report', ReportService::REPORTS)->name('report.show');
        Route::get('{report}/export', [ReportController::class, 'export'])->whereIn('report', ReportService::REPORTS)->name('report.export');
    });
    Route::prefix('time-tracking')->group(function () {
        Route::middleware('permission:time-entry.create')->group(function () {
            Route::get('timer', [TimerController::class, 'show'])->name('timer.show');
            Route::post('timer/start', [TimerController::class, 'start'])->name('timer.start');
            Route::post('timer/pause', [TimerController::class, 'pause'])->name('timer.pause');
            Route::post('timer/resume', [TimerController::class, 'resume'])->name('timer.resume');
            Route::post('timer/stop', [TimerController::class, 'stop'])->name('timer.stop');
            Route::delete('timer', [TimerController::class, 'discard'])->name('timer.discard');
        });
        Route::middleware('permission:time-entry.access')->group(function () {
            Route::get('timesheets/mine', [TimesheetController::class, 'mine'])->name('timesheet.mine');
            Route::post('timesheets/submit', [TimesheetController::class, 'submit'])->name('timesheet.submit');
            Route::post('timesheets/withdraw', [TimesheetController::class, 'withdraw'])->name('timesheet.withdraw');
            // Owners and approvers; the service checks which.
            Route::get('timesheets/{timesheet}', [TimesheetController::class, 'show'])->whereNumber('timesheet')->name('timesheet.show');
        });
        Route::get('timesheets/approvals', [TimesheetController::class, 'approvals'])->middleware('permission:time-entry.access')->name('timesheet.approvals');
        Route::post('timesheets/{timesheet}/approve', [TimesheetController::class, 'approve'])->middleware('permission:time-entry.access')->name('timesheet.approve');
        Route::post('timesheets/{timesheet}/reject', [TimesheetController::class, 'reject'])->middleware('permission:time-entry.access')->name('timesheet.reject');
        Route::post('timesheets/{timesheet}/reopen', [TimesheetController::class, 'reopen'])->middleware('permission:time-entry.access')->name('timesheet.reopen');
        Route::get('locks', [TimesheetController::class, 'locks'])->middleware('permission:timesheet.lock')->name('time-lock.index');
        Route::post('locks', [TimesheetController::class, 'setLock'])->middleware('permission:timesheet.lock')->name('time-lock.store');
        Route::apiResource('time-entry', TimeEntryController::class)
            ->parameters(['time-entry' => 'timeEntry'])->middleware('permission:time-entry');
    });

    Route::prefix('setting/integrations')->group(function () {
        $integrationGroups = array_keys(config('integrations', []));

        Route::get('/', [IntegrationSettingController::class, 'index'])->middleware('permission:integration.access')->name('integration.index');
        Route::put('{group}', [IntegrationSettingController::class, 'update'])->middleware('permission:integration.edit')->whereIn('group', $integrationGroups)->name('integration.update');
        Route::post('{group}/test', [IntegrationSettingController::class, 'test'])->middleware(['permission:integration.edit', 'throttle:10,1'])->whereIn('group', $integrationGroups)->name('integration.test');
    });

    Route::prefix('meeting')->group(function () {
        Route::get('summary', [MeetingController::class, 'summary'])->middleware('permission:meeting.access')->name('meeting.summary');
        Route::get('requests', [MeetingRequestController::class, 'index'])->middleware('permission:meeting.access')->name('meeting.requests');
        Route::get('decisions', [MeetingOutcomeController::class, 'decisionLog'])->middleware('permission:meeting.access')->name('meeting.decision.log');
        Route::post('conflicts', [MeetingController::class, 'conflicts'])->middleware('permission:meeting.access')->name('meeting.conflicts');
        Route::post('availability', [MeetingController::class, 'availability'])->middleware('permission:meeting.access')->name('meeting.availability');
        Route::get('conference-providers', [MeetingController::class, 'conferenceProviders'])->middleware('permission:meeting.access')->name('meeting.conference-providers');
        Route::get('form-context', [MeetingController::class, 'formContext'])->middleware('permission:meeting.create')->name('meeting.form-context');
        // Cancelling keeps the meeting in history, so there is no delete.
        Route::apiResource('meeting', MeetingController::class)->except('destroy')->middleware('permission:meeting');
        Route::prefix('meeting/{meeting}')->group(function () {
            Route::post('cancel', [MeetingController::class, 'cancel'])->middleware('permission:meeting.destroy')->name('meeting.cancel');
            Route::post('rsvp', [MeetingController::class, 'rsvp'])->middleware('permission:meeting.access')->name('meeting.rsvp');
            Route::post('confirm', [MeetingRequestController::class, 'confirm'])->middleware('permission:meeting.edit')->name('meeting.confirm');
            Route::post('conference/sync', [MeetingController::class, 'syncConference'])->middleware('permission:meeting.edit')->name('meeting.conference.sync');
            Route::post('calendar/sync', [MeetingController::class, 'syncCalendar'])->middleware('permission:meeting.edit')->name('meeting.calendar.sync');
            Route::post('attendance', [MeetingController::class, 'attendance'])->middleware('permission:meeting.edit')->name('meeting.attendance');
            Route::put('agenda', [MeetingController::class, 'agenda'])->middleware('permission:meeting.edit')->name('meeting.agenda');
            Route::get('activities', [MeetingController::class, 'activities'])->middleware('permission:meeting.access')->name('meeting.activities');
            Route::get('minutes', [MeetingMinutesController::class, 'show'])->middleware('permission:meeting.access')->name('meeting.minutes.show');
            // The organizer or chair approves; the service checks who may approve.
            Route::post('minutes/approve', [MeetingMinutesController::class, 'approve'])->middleware('permission:meeting.access')->name('meeting.minutes.approve');
            Route::post('minutes/return', [MeetingMinutesController::class, 'returnToDraft'])->middleware('permission:meeting.access')->name('meeting.minutes.return');
            Route::middleware('permission:meeting.edit')->group(function () {
                Route::put('minutes', [MeetingMinutesController::class, 'update'])->name('meeting.minutes.update');
                Route::post('minutes/submit', [MeetingMinutesController::class, 'submit'])->name('meeting.minutes.submit');
                Route::post('minutes/revise', [MeetingMinutesController::class, 'revise'])->name('meeting.minutes.revise');
            });
            Route::middleware('permission:meeting.edit')->scopeBindings()->group(function () {
                Route::post('decisions', [MeetingOutcomeController::class, 'storeDecision'])->name('meeting.decision.store');
                Route::put('decisions/{decision}', [MeetingOutcomeController::class, 'updateDecision'])->name('meeting.decision.update');
                Route::delete('decisions/{decision}', [MeetingOutcomeController::class, 'destroyDecision'])->name('meeting.decision.destroy');
                Route::post('risks', [MeetingOutcomeController::class, 'storeRisk'])->name('meeting.risk.store');
                Route::put('risks/{risk}', [MeetingOutcomeController::class, 'updateRisk'])->name('meeting.risk.update');
                Route::delete('risks/{risk}', [MeetingOutcomeController::class, 'destroyRisk'])->name('meeting.risk.destroy');
            });
            Route::get('agenda/versions', [MeetingPreparationController::class, 'agendaVersions'])->middleware('permission:meeting.access')->name('meeting.agenda.versions');
            Route::post('agenda/versions/{version}/restore', [MeetingPreparationController::class, 'restoreAgendaVersion'])->middleware('permission:meeting.edit')->whereNumber('version')->name('meeting.agenda.restore');
            // Owners tick their own checklist items; the service checks who may change what.
            Route::put('preparation-items/{preparationItem}', [MeetingPreparationController::class, 'updateItem'])->middleware('permission:meeting.access')->scopeBindings()->name('meeting.prep.update');
            Route::middleware('permission:meeting.edit')->scopeBindings()->group(function () {
                Route::post('preparation-items', [MeetingPreparationController::class, 'storeItem'])->name('meeting.prep.store');
                Route::post('preparation-items/reorder', [MeetingPreparationController::class, 'reorderItems'])->name('meeting.prep.reorder');
                Route::delete('preparation-items/{preparationItem}', [MeetingPreparationController::class, 'destroyItem'])->name('meeting.prep.destroy');
                Route::get('carry-forward', [MeetingPreparationController::class, 'carryForwardCandidates'])->name('meeting.carry-forward.index');
                Route::post('carry-forward', [MeetingPreparationController::class, 'carryForward'])->name('meeting.carry-forward.store');
            });

            // Owners defer their own items and every participant answers feedback; the service checks who may.
            Route::middleware('permission:meeting.access')->scopeBindings()->group(function () {
                Route::post('action-items/{actionItem}/defer', [MeetingFollowUpController::class, 'defer'])->name('meeting.action-item.defer');
                Route::get('feedback', [MeetingFollowUpController::class, 'feedback'])->name('meeting.feedback.show');
                Route::put('feedback', [MeetingFollowUpController::class, 'saveFeedback'])->name('meeting.feedback.save');
            });

            Route::middleware('permission:meeting.edit')->scopeBindings()->group(function () {
                Route::post('action-items', [MeetingActionItemController::class, 'store'])->name('meeting.action-item.store');
                Route::put('action-items/{actionItem}', [MeetingActionItemController::class, 'update'])->name('meeting.action-item.update');
                Route::delete('action-items/{actionItem}', [MeetingActionItemController::class, 'destroy'])->name('meeting.action-item.destroy');
                Route::post('action-items/convert-all', [MeetingActionItemController::class, 'convertAll'])->name('meeting.action-item.convert-all');
                Route::post('action-items/{actionItem}/convert', [MeetingActionItemController::class, 'convert'])->name('meeting.action-item.convert');
            });
        });
    });
});
