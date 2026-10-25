# Enterprise Work Management System

## Module-wise Functional Specification (MFS)

**Document type:** Product / Functional Specification\
**Product:** Enterprise Work Management Platform\
**Initial delivery:** Laravel API + Web Portal\
**Future delivery:** Mobile application, integrations, optional local
AI\
**Document status:** Baseline specification for incremental
implementation

------------------------------------------------------------------------

## 1. Product Overview

The platform will help organizations plan work, manage projects and
tasks, run meetings, convert decisions into assigned actions, track
time, and measure delivery performance. It must reuse the existing
Laravel + Vuexy boilerplate rather than being built as a new
application.

### 1.1 Primary workflow

`Planning → Projects → Tasks → Assignment & Collaboration → Meetings → Decisions → Action Items → Task Execution → Time Tracking → Reporting → Performance Improvement`

### 1.2 Initial implementation principles

-   Deliver API and web Portal first; the mobile application is out of
    scope for the initial release.
-   Reuse existing authentication, authorization, organization,
    employee, and configuration modules.
-   Follow the repository's existing Laravel and Vuexy patterns.
-   Use JavaScript in the frontend; do not introduce TypeScript.
-   Do not add dependencies, starter kits, or paid services without
    explicit approval.
-   Do not require a paid AI API. Initial "smart" features must use
    deterministic rules, templates, and structured data.
-   Implement incrementally by module. Do not build the entire product
    in one unreviewed change.
-   Preserve existing data and user changes; do not perform destructive
    Git or database operations.

------------------------------------------------------------------------

## 2. Existing Technical Environment and Constraints

### 2.1 Backend

-   Laravel 13, PHP 8.4, JSON API.
-   API base path: `/api/v1`.
-   Passport API authentication.
-   MySQL as the primary database.
-   Pest feature tests, including in-memory SQLite compatibility.
-   Existing module layers:
    -   `app/Http/Controllers/v1/<Domain>`
    -   `app/Services/<Domain>`
    -   `app/Http/Requests/<Domain>`
    -   `app/Http/Resources/<Domain>`
    -   `app/Models/<Domain>`
    -   `database/factories/<Domain>`
    -   `tests/Feature/<Domain>`
-   Controllers should remain thin. Business rules belong in services
    and appropriate domain models/policies.
-   Use database transactions for multi-step writes and enforce
    integrity in the database where practical.
-   Follow existing response conventions:
    -   Standard action: `{status, message, data}`
    -   Paginated list: use the established Laravel Resource collection
        format.
-   Use existing `dataFilter()` and pagination conventions where
    appropriate.
-   Keep the existing `Configaration` namespace spelling where the
    repository requires it.

### 2.2 Frontend

-   Vuexy 9.2 SPA under `resources/js/frontend/`.
-   Vue 3, Vuetify, Pinia, JavaScript only.
-   Reuse `$api`, `useApi`, existing CRUD/form/error utilities, alerts,
    route conventions, navigation, and permission mapping.
-   Follow the existing `pages/`, `views/`, and `store/features/`
    structure.
-   Do not introduce a second API client or state-management approach
    without approval.

### 2.3 Existing capabilities to reuse

-   Authentication: email login, SSO, 2FA, password reset, login logs,
    session/token handling.
-   Authorization: roles, permissions, permission groups, permission
    middleware.
-   Organization: company, branch, department, team, designation.
-   Employee.
-   Configuration, including gender.
-   Existing user and employee action-tracking traits and organizational
    data-scope helpers, where applicable.

### 2.4 Access-control baseline

-   Define permission slugs consistently with the existing system:
    `<module>.access`, `<module>.create`, `<module>.edit`,
    `<module>.destroy`.
-   Use existing permission middleware and role seeding conventions.
-   Respect company, branch, department, and team access scopes.
-   Apply authorization to every read, write, export, attachment
    download, and related-record lookup---not only the main page.
-   Treat confidential meetings, minutes, files, and employee-related
    information as restricted data.
-   Avoid global-scope assumptions that break CLI, queue, seed, or test
    execution.

------------------------------------------------------------------------

## 3. Organization, Employee, and Work Context

This product builds on the existing Organization and Employee modules.

### Functional requirements

1.  Work records must be associated with the appropriate company and,
    when relevant, branch, department, team, and employee.
2.  The system must respect existing user scope permissions.
3.  Assignment controls must show only employees the current user is
    allowed to discover and assign, subject to the relevant business
    policy.
4.  A user's access to a project or task must not automatically grant
    access to unrelated confidential meeting records.
5.  Deactivated or inaccessible employees must be handled safely in new
    assignments and historical records.
6.  Historical records should retain their original actor, owner, and
    assignment references where referential integrity permits; avoid
    silently rewriting history when an employee changes department or
    leaves.
7.  Use the existing employee identity and user identity consistently.
    Do not create duplicate employee or user records for this product.

### Acceptance criteria

-   Users cannot access records outside their authorized organizational
    scope.
-   Cross-company and cross-branch access is explicitly authorized.
-   Assignment and filtering behavior is covered by feature tests.
-   Existing organization and employee functionality remains unchanged.

------------------------------------------------------------------------

## 4. Module 1 --- Task and Subtask Management

### 4.1 Purpose

Provide a complete, auditable lifecycle for individual work items, from
creation and assignment through review, completion, and reopening.

### 4.2 Functional requirements

#### Task creation and details

-   Create tasks with a unique identifier, title, description, creator,
    creation time, and current status.
-   Support optional project, milestone, parent task, department/team,
    and meeting action-item source.
-   Support priority: `Low`, `Medium`, `High`, `Urgent`.
-   Support configurable task statuses and workflows, subject to
    authorized configuration.
-   Support start date, due date, estimate, and optional completion
    date.
-   Support tags, custom fields, attachments, and acceptance criteria.
-   Record the origin of a task when created from a meeting action item,
    template, or duplicate.

#### Subtasks and checklists

-   Support parent tasks, subtasks, and nested subtasks.
-   Prevent a task from being its own parent and prevent circular
    parent-child relationships.
-   Support ordered checklist items with completion state and optional
    assignee/due date if justified by the UI.
-   Define how parent progress is calculated from child tasks and
    checklist completion; show the calculation consistently.
-   Do not automatically mark a parent complete if required child work
    remains incomplete unless an explicitly configured rule allows it.

#### Assignment and collaboration

-   Support one primary assignee and, where business rules permit,
    additional assignees or supporting members.
-   Support followers/watchers who receive relevant updates without
    becoming assignees.
-   Allow authorized users to change assignments and record the change
    in activity history.
-   Support comments and threaded replies, mentions, and file
    attachments.
-   Notify relevant users for assignment, mention, due-date, status, and
    review events according to notification preferences.

#### Dependencies and scheduling

-   Support task dependencies such as "blocked by" and "blocks".
-   Prevent dependency cycles.
-   Show blocked tasks and the reason they are blocked.
-   Support recurring tasks with an explicit recurrence rule, timezone,
    next occurrence, and end condition.
-   Define whether a recurring occurrence is generated before or after
    the previous occurrence is completed; avoid accidental duplicate
    generation.
-   Date and timezone behavior must be consistent between API, portal,
    and stored values.

#### Reuse and bulk actions

-   Create tasks from templates.
-   Duplicate a task with explicit choices for copying subtasks,
    checklist, attachments, comments, assignees, dates, and
    dependencies.
-   Support authorized bulk updates for selected tasks.
-   Validate each bulk action and report per-record failures; do not
    silently partially succeed without a clear response.

#### Review and completion

-   Support optional review/approval steps for workflows that require
    them.
-   Capture acceptance criteria and review outcome where enabled.
-   Support completion, reopening, cancellation, and status transitions
    only when permitted by the configured workflow.
-   Preserve transition history and the actor/reason when required.

### 4.3 Core data concepts

`Task`, `TaskStatus/Workflow`, `TaskAssignment`, `TaskFollower`,
`TaskChecklistItem`, `TaskDependency`, `TaskTag`,
`TaskCustomFieldValue`, `TaskAttachment`, `TaskComment`, `TaskActivity`,
`TaskTemplate`, `TaskRecurrence`.

Reuse existing organization and employee entities.

### 4.4 Key business rules

-   Due date cannot precede start date unless a documented exception
    applies.
-   A completed task must have a completion timestamp; reopening must
    not erase previous history.
-   A user may not view or modify a task merely by guessing its ID.
-   Deleting a task with children, time entries, meeting links, or audit
    history must follow an explicit archival/retention policy. Prefer
    safe archival over destructive deletion.
-   Dependency creation must be transaction-safe and cycle-safe.
-   Changes to task state must be validated server-side, not trusted
    from the UI.

### 4.5 Acceptance criteria

-   CRUD, filtering, pagination, sorting, and permission checks work.
-   Nested task relationships cannot form cycles.
-   Dependency cycles are rejected.
-   Unauthorized users cannot read or update tasks outside their scope.
-   Status transitions and completion/reopen history are tested.
-   Duplicate and recurring generation do not create unintended
    duplicate records.
-   Tests run under SQLite-compatible test configuration.

------------------------------------------------------------------------

## 5. Module 2 --- Project and Portfolio Management

### 5.1 Purpose

Group tasks into projects and provide project-level planning, progress,
ownership, health, and portfolio oversight.

### 5.2 Functional requirements

-   Create, edit, view, archive, and restore projects according to
    permission.
-   Store project code, name, description, owner/manager, members,
    organization scope, planned start/end, actual dates, and status.
-   Support project templates and project duplication.
-   Support milestones, deliverables, and target dates.
-   Associate tasks with projects and optionally milestones.
-   Show task counts by status, completed work, overdue work, blocked
    work, and overall progress.
-   Track project health using transparent, configurable rules such as
    schedule variance, overdue critical tasks, unresolved blockers, and
    milestone slippage.
-   Support optional budget and cost tracking where authorized; do not
    imply accounting-grade finance unless a separate finance scope is
    approved.
-   Support cross-project dependencies when permitted and ensure both
    projects are visible to the current user.
-   Provide portfolio-level views across accessible projects, with
    filters by owner, department, status, date, and health.
-   Preserve project history when archived; archival must not silently
    delete tasks or meeting links.

### 5.3 Core data concepts

`Project`, `ProjectMember`, `ProjectTemplate`, `ProjectMilestone`,
`ProjectDeliverable`, `ProjectDependency`, `ProjectActivity`, optional
`ProjectBudget/CostEntry`.

### 5.4 Business rules

-   Project access does not bypass task-level or confidential meeting
    authorization.
-   Progress calculation must be defined and stable---for example,
    completed eligible tasks divided by total eligible tasks. Document
    how cancelled tasks and weighted tasks affect progress.
-   Project health must expose the rules/reasons that produced its
    state; avoid an unexplained opaque score.
-   Cross-project dependencies must not expose inaccessible project
    details.

### 5.5 Acceptance criteria

-   Project lifecycle and membership permissions work.
-   Project progress and health values are reproducible from documented
    rules.
-   Archived projects remain available to authorized historical
    reporting.
-   Portfolio results are scope-filtered and paginated.

------------------------------------------------------------------------

## 6. Module 3 --- Work Views, Search, Filters, and Saved Views

### 6.1 Purpose

Provide useful ways to inspect work without duplicating the underlying
task/project data model.

### 6.2 Required views

-   List view.
-   Kanban board grouped by workflow status.
-   Calendar view based on dates.
-   Timeline/Gantt-style view showing duration and dependencies, if
    supported by the current UI capabilities.
-   Table view with configurable visible columns.
-   My Tasks and Team Tasks.
-   Workload view for employee capacity and assignments.
-   Project and portfolio views.

### 6.3 Functional requirements

-   Filter by status, priority, assignee, creator, project, milestone,
    organization, tags, due date, and blocked/overdue state.
-   Support sorting and pagination for list-based APIs.
-   Support combined filters with clearly defined AND/OR semantics.
-   Allow users to save personal views; shared/team views require
    explicit permissions.
-   Preserve view settings such as selected columns, grouping, sort
    order, and filter criteria.
-   Provide empty, loading, error, and unauthorized states.
-   Do not fetch every task into the browser merely to filter it locally
    at scale.
-   Ensure each view uses the same server-side access rules.

### 6.4 Acceptance criteria

-   All views reflect the same task state and permissions.
-   Filter combinations are validated and tested.
-   Saved views can be created, updated, deleted, and loaded by their
    authorized owner/audience.
-   Large result sets are handled by server-side filtering and
    pagination.

------------------------------------------------------------------------

## 7. Module 4 --- Collaboration, Comments, Files, and Audit History

### 7.1 Purpose

Keep task/project collaboration attached to the work record and provide
traceability.

### 7.2 Functional requirements

-   Support comments and threaded replies on tasks and, where
    applicable, projects and meetings.
-   Support @mentions and notify mentioned users when authorized to
    access the record.
-   Support attachments with metadata, uploader, upload time, file size,
    MIME type, and storage reference.
-   Enforce upload size/type rules and private access checks for file
    download.
-   Support attachment replacement/version history only where required;
    do not overwrite prior versions silently.
-   Record important activity events: creation, assignment changes,
    status transitions, due-date changes, priority changes, comments,
    approvals, and archive/restore actions.
-   Support followers/watchers and notification preferences.
-   Support internal notes only when the record type has an explicit
    internal/confidential visibility policy.
-   Support review/approval comments and decision history where
    configured.
-   Preserve audit records according to the agreed retention policy.

### 7.3 Security requirements

-   Never expose private storage URLs or attachments without
    authorization.
-   Validate access to parent records before serving nested
    comments/files.
-   Mentions and notifications must not leak titles or content of
    inaccessible records.
-   Sanitize/render user-authored content safely; do not treat arbitrary
    uploaded files or HTML as trusted.

### 7.4 Acceptance criteria

-   Activity history identifies actor, event, timestamp, and relevant
    change data.
-   Unauthorized attachment download is rejected.
-   Mention notifications respect access permissions.
-   Audit events cannot be silently modified through ordinary CRUD
    endpoints.

------------------------------------------------------------------------

## 8. Module 5 --- Time Tracking and Timesheets

### 8.1 Purpose

Track effort against tasks and projects and compare estimates with
actual work.

### 8.2 Functional requirements

-   Allow manual time entry against a task and optionally a project.
-   Support timer start, pause/stop, and recovery from interrupted
    browser sessions, if timers are enabled.
-   Store start/end timestamps or a validated duration, entry author,
    work date, description, and billable/non-billable classification
    where relevant.
-   Show estimated time versus recorded actual time.
-   Support weekly timesheets and submission/approval workflows if
    enabled.
-   Support correction/rejection with an audit trail.
-   Report overtime/capacity only according to organization-defined
    working schedules and policy.
-   Restrict editing of approved or locked periods to authorized roles.
-   Avoid overlapping active timers for the same employee unless the
    product explicitly supports concurrent tracking.
-   Define rounding and timezone rules before implementation.

### 8.3 Core data concepts

`TimeEntry`, optional `TimerSession`, `Timesheet`, `TimesheetApproval`,
`WorkSchedule/Capacity` (reuse existing configuration if available).

### 8.4 Acceptance criteria

-   Invalid durations and unauthorized entries are rejected.
-   Timer operations are idempotent and cannot create duplicate active
    sessions.
-   Approved time entries follow the correction policy.
-   Reports aggregate time correctly by employee, task, project, and
    period.

------------------------------------------------------------------------

## 9. Module 6 --- Reporting, Analytics, and Performance Insights

### 9.1 Purpose

Provide transparent operational insights about delivery, workload,
delays, and effort.

### 9.2 Required reports

-   Task completion and status distribution.
-   Overdue and blocked tasks.
-   Project progress, milestone delay, and project health.
-   Employee/team workload and capacity.
-   Estimate versus actual time.
-   Recurring task completion and missed occurrences.
-   Sprint velocity/burndown only if a sprint concept is implemented.
-   Meeting effectiveness and action-item execution.
-   Custom date-range reports and exportable summaries, subject to
    permissions.
-   Optional scheduled reports in a later phase.

### 9.3 Functional requirements

-   Every metric must have a documented formula, scope, exclusions, and
    date basis.
-   Apply company/branch/department/team permissions before aggregation.
-   Avoid exposing individual performance data to users who are not
    authorized to see it.
-   Separate raw facts from derived metrics.
-   Handle cancelled tasks, reopened tasks, scope changes, future tasks,
    and tasks transferred between teams fairly.
-   Exports must apply the same access rules as on-screen reports.
-   Use aggregation queries and indexes appropriate to observed usage;
    do not introduce a complex analytics warehouse before there is a
    demonstrated need.

### 9.4 Acceptance criteria

-   Metrics reconcile with source records for test fixtures.
-   Reports are scope-filtered.
-   Date ranges, timezone behavior, and exclusions are documented.
-   Export output contains only fields the requesting user can access.

------------------------------------------------------------------------

## 10. Module 7 --- Meeting Scheduling and Participant Management

### 10.1 Purpose

Schedule one-time, recurring, and ad-hoc meetings with clear ownership,
attendance, and change history.

### 10.2 Functional requirements

-   Create meetings with title, purpose, organizer, host/chair,
    start/end, timezone, meeting type, location/room, optional online
    link, agenda, and visibility level.
-   Support required and optional participants.
-   Support RSVP states such as invited, accepted, declined, tentative,
    and attended, plus apologies/no-show where appropriate.
-   Detect participant availability conflicts using available
    calendar/meeting data.
-   Support one-time and recurring meeting series, including exceptions
    to individual occurrences.
-   Preserve rescheduling and cancellation history.
-   Send invitations, reminders, updates, and cancellation notices
    through available notification mechanisms.
-   Allow authorized users to record objectives, expected outcomes, and
    pre-reading.
-   Keep external calendar/email/video integrations optional until
    credentials, provider choices, and security requirements are
    approved.
-   Store timestamps consistently and display them in the relevant
    timezone.

### 10.3 Core data concepts

`Meeting`, `MeetingSeries`, `MeetingOccurrence` if needed,
`MeetingParticipant`, `MeetingInvitation/RSVP`, `MeetingAttachment`.

### 10.4 Business rules

-   End time must be after start time.
-   Recurrence generation must avoid duplicate occurrences and preserve
    exceptions.
-   A recurring series edit must clearly specify whether it affects one
    occurrence, future occurrences, or the entire series.
-   Participants must not see confidential meeting details without
    permission.
-   Conflict detection should distinguish a warning from a hard block,
    according to organization policy.

### 10.5 Acceptance criteria

-   Meeting creation, rescheduling, cancellation, and RSVP are audited.
-   Recurrence and timezone tests cover boundary cases.
-   Conflicting meetings are detected according to the defined policy.
-   Confidential meeting access is enforced server-side.

------------------------------------------------------------------------

## 11. Module 8 --- Meeting Room and Resource Booking

### 11.1 Purpose

Manage meeting rooms and book rooms/resources without double booking.

### 11.2 Functional requirements

-   Maintain a room directory by company/branch, including name/code,
    capacity, location, equipment, accessibility notes, and active
    status.
-   Provide room availability by date/time and filters for capacity,
    branch, and equipment.
-   Book rooms for a meeting and support additional resources such as
    projectors or video-conferencing equipment where required.
-   Support setup/catering requests and approval where applicable.
-   Support maintenance/unavailable time blocks.
-   Support cancellation policy, check-in, no-show handling, and
    automatic or manual release of unused reservations where configured.
-   Support online meeting details even when no physical room is booked.
-   Provide room utilization reports for authorized users.

### 11.3 Core data concepts

`MeetingRoom`, `MeetingRoomBooking`, `MeetingResource`,
`MeetingResourceBooking`, `RoomMaintenanceBlock`, optional
`RoomBookingApproval`.

### 11.4 Integrity requirements

-   Prevent overlapping bookings for the same room and time window.
-   Prevent overlapping reservations for exclusive resources where
    required.
-   Handle concurrent booking requests safely using transactions and
    database constraints/locking appropriate to the database.
-   Exclude cancelled bookings from active conflict checks while
    preserving their history.
-   Validate that the room belongs to an organization/branch accessible
    to the requester.

### 11.5 Acceptance criteria

-   Two concurrent requests cannot successfully reserve the same
    exclusive room for overlapping times.
-   Maintenance blocks prevent booking.
-   Capacity and branch filters work.
-   Cancellation and check-in/no-show states are audited.

------------------------------------------------------------------------

## 12. Module 9 --- Meeting Agenda and Preparation

### 12.1 Purpose

Make meetings outcome-oriented and ensure participants are prepared.

### 12.2 Functional requirements

-   Create ordered agenda items with title, description,
    presenter/discussion owner, time allocation, expected outcome, and
    supporting documents.
-   Support meeting objectives and expected decisions.
-   Carry forward unresolved actions from the previous occurrence of a
    recurring meeting, subject to user review and access rights.
-   Attach pre-reading materials and reference links.
-   Provide a preparation checklist and readiness indicator.
-   Support agenda editing, version history, and optional
    organizer/manager approval.
-   Allow agenda items to be reordered and record relevant changes.
-   Warn when the total allocated agenda time materially exceeds the
    scheduled meeting duration.

### 12.3 Core data concepts

`MeetingAgendaItem`, `MeetingPreparationItem`, `MeetingAgendaVersion` or
equivalent audit history.

### 12.4 Acceptance criteria

-   Agenda ordering and time allocation are preserved.
-   Previous action carry-forward is explicit and does not create
    duplicate action items.
-   Readiness state is derived from documented checklist rules.
-   Only authorized participants can access restricted pre-reading
    material.

------------------------------------------------------------------------

## 13. Module 10 --- Meeting Minutes, Decisions, and Action Items

### 13.1 Purpose

Create an authoritative record of what happened, what was decided, and
what work must follow.

### 13.2 Functional requirements

-   Record attendees, absentees, apologies, and meeting start/end or
    actual duration where required.
-   Record discussion notes against individual agenda items.
-   Store decisions as separate records, including decision statement,
    rationale, decision owner, date, status, and relevant agenda item.
-   Store action items as separate records, including title,
    description, owner, supporting members, due date, priority, status,
    and source agenda item.
-   Record risks, issues, blockers, and unresolved topics.
-   Support draft, review, approval, publication/distribution, and
    revision history for minutes.
-   Support confidential sections or restricted notes with separate
    access rules.
-   Allow authorized participants to propose corrections while
    preserving approved versions and audit history.
-   Link minutes to the meeting and, for recurring meetings, to the
    correct occurrence.
-   Track whether decisions have been implemented where a linked task or
    explicit implementation status exists.

### 13.3 Core data concepts

`MeetingMinutes`, `MeetingMinuteVersion`, `MeetingDiscussionNote`,
`MeetingDecision`, `MeetingActionItem`, `MeetingRisk/Issue` (or
equivalent structured records), `MeetingMinutesApproval`.

### 13.4 Business rules

-   Discussion notes, decisions, and action items must not be
    represented as one unstructured text field only.
-   Approval must preserve the approved version; edits after approval
    must create a revision or return minutes to draft according to
    policy.
-   Action owners and due dates should be validated before approval when
    required by policy.
-   Confidential notes must be excluded from ordinary exports and
    notifications unless the recipient is authorized.
-   Deleting a meeting must not silently destroy approved minutes or
    their audit history.

### 13.5 Acceptance criteria

-   Approved minutes can be traced to a meeting occurrence and
    author/approver.
-   Decisions and action items are individually queryable.
-   Revision history is retained.
-   Confidential content is inaccessible to unauthorized users.

------------------------------------------------------------------------

## 14. Module 11 --- Convert Meeting Action Items into Tasks

### 14.1 Purpose

Turn approved meeting commitments into trackable tasks without losing
the relationship to the source decision and minutes.

### 14.2 Functional requirements

-   Allow an authorized user to create a task draft from a meeting
    action item.
-   Map action-item title, description, owner, supporting members,
    priority, due date, project/department, estimate, dependency, and
    acceptance criteria where those fields exist.
-   Allow mapping review and edits before task creation.
-   Support manager review and bulk approval when configured.
-   Link the created task to the source action item, minutes, meeting,
    and relevant decision where applicable.
-   Detect potential duplicate task creation and prevent duplicate
    active links for the same action item unless an explicit exception
    is approved.
-   Track task creation state and failure reason.
-   Update action-item execution status from the linked task according
    to a documented mapping; do not overwrite the historical meeting
    record.
-   Handle task cancellation, reopening, reassignment, and due-date
    changes without losing the source link.

### 14.3 Core data concepts

`MeetingActionTaskLink` or an equivalent explicit foreign-key
relationship and task-origin metadata.

### 14.4 Business rules

-   Task creation must be transactional and idempotent.
-   A repeated request must return or reference the existing linked task
    rather than create a duplicate.
-   The action item remains the meeting record of the commitment; the
    task is the execution record.
-   Task status and action-item status are related but distinct. Define
    mapping states such as `open`, `task_created`, `in_progress`,
    `completed`, `cancelled`, and `needs_review` as appropriate.
-   Any bulk creation failure must be reported per action item.

### 14.5 Acceptance criteria

-   Action items can be converted to tasks with reviewable field
    mapping.
-   Duplicate requests do not create duplicate tasks.
-   Source links remain intact after task updates.
-   Task completion updates the action item's derived execution state
    according to policy.
-   Permission and scope checks cover both the meeting and target
    project/task.

------------------------------------------------------------------------

## 15. Module 12 --- Meeting Follow-up and Effectiveness Analytics

### 15.1 Purpose

Measure both meeting quality and the execution of commitments that
emerge from meetings.

### 15.2 Separate measurement dimensions

**Meeting effectiveness** measures whether the meeting itself was useful
and outcome-oriented.

**Action execution performance** measures whether decisions and action
items were implemented on time.

Do not combine these into one unexplained score.

### 15.3 Functional requirements

-   Show open, completed, overdue, deferred, and repeatedly deferred
    action items.
-   Track action completion rate and on-time completion rate.
-   Track decision implementation where implementation is explicitly
    recorded.
-   Carry forward unresolved action items to the next occurrence of
    recurring meetings with user review and duplicate prevention.
-   Escalate overdue actions based on configurable rules, notifying the
    owner and authorized manager.
-   Show recurring meeting history and trends.
-   Support department/project follow-up views based on permissions.
-   Collect optional participant feedback after a meeting.
-   Measure meeting duration and overrun against the scheduled duration.
-   Provide meeting effectiveness reports with transparent definitions
    and exclusions.
-   Record deferment reason and history rather than simply changing the
    due date without trace.

### 15.4 Candidate metrics

-   Agenda completion rate.
-   Decisions recorded per meeting.
-   Scheduled versus actual duration and overrun.
-   Participant feedback score/response rate.
-   Action-item completion rate.
-   On-time action-item completion rate.
-   Number/rate of overdue actions.
-   Carry-forward/deferment rate.
-   Decision implementation rate.
-   Room utilization and no-show rate, if room booking is enabled.

### 15.5 Metric safeguards

-   Exclude future-due actions from overdue counts.
-   Treat cancelled meetings separately from completed meetings.
-   Define how reopened tasks and scope changes affect completion
    statistics.
-   Avoid penalizing a team for actions assigned outside its scope
    without documenting the rule.
-   Do not infer individual performance from incomplete or unauthorized
    data.

### 15.6 Acceptance criteria

-   Metric formulas and exclusions are documented.
-   Reports reconcile with source meeting/action/task records.
-   Escalations are idempotent and do not spam users.
-   Recurring meeting carry-forward does not duplicate action items.

------------------------------------------------------------------------

## 16. Module 13 --- Notifications and Reminders

### 16.1 Purpose

Notify users about relevant work and deadlines without leaking
restricted information or generating excessive noise.

### 16.2 Functional requirements

-   Support in-app notifications for assignments, mentions,
    comments/replies, status changes, approvals, due dates, meeting
    invitations, RSVP changes, room booking outcomes, minutes approval,
    and overdue action items.
-   Support read/unread state and mark-as-read operations.
-   Provide preference controls where supported by the existing
    architecture.
-   Use queued delivery when the repository already supports it and when
    asynchronous delivery is justified.
-   Make reminder jobs idempotent and prevent duplicate reminders for
    the same event/window.
-   Keep email, push, SMS, and third-party messaging integrations
    optional until explicitly selected and configured.
-   Notification payloads must not expose confidential details to
    unauthorized recipients.

### 16.3 Acceptance criteria

-   Notification creation is tied to valid business events.
-   Duplicate job execution does not create repeated reminders.
-   Access revocation prevents later disclosure through notification
    links.
-   Notification links re-check authorization when opened.

------------------------------------------------------------------------

## 17. Module 14 --- Rules-Based Intelligence (No Paid AI API)

### 17.1 Purpose

Deliver useful assistance through deterministic rules, templates, and
structured calculations without requiring a paid AI API.

### 17.2 Initial capabilities

#### Task breakdown suggestions

-   Offer task/subtask templates based on task category, project type,
    or user-selected template.
-   Make generated suggestions editable before saving.
-   Do not claim that deterministic templates are generative AI.

#### Smart scheduling

-   Use working days, employee availability, estimates, due dates,
    dependencies, and current workload.
-   Explain why a suggested schedule was produced.
-   Treat recommendations as suggestions, not automatic commitments,
    unless the user explicitly confirms.

#### Risk detection

-   Flag risks using rules such as overdue critical tasks, unresolved
    blockers, milestone slippage, inactive tasks, and workload exceeding
    configured capacity.
-   Show the rule/reason that triggered each risk.
-   Allow authorized users to dismiss or acknowledge a risk with
    history.

#### Project summaries

-   Build summaries from structured counts, status changes, milestones,
    blockers, and recent activity.
-   Clearly distinguish generated summaries from user-authored notes.

#### Workload recommendations

-   Compare assigned estimates with configured employee capacity and
    availability.
-   Use only available, authorized skill/role metadata if it exists.
-   Avoid automatically reallocating tasks without user confirmation.

#### Natural-language-like search

-   Support a limited, documented set of Bangla/English patterns that
    map to validated filters, such as "my overdue tasks" or "high
    priority tasks due this week".
-   Fall back to ordinary keyword search when a pattern is not
    recognized.
-   Never execute arbitrary SQL or accept unvalidated filter
    expressions.

### 17.3 Future optional capability

A local/self-hosted language model may be evaluated later. It must be an
explicitly approved, separately scoped capability with resource,
privacy, security, and operational analysis.

### 17.4 Acceptance criteria

-   Results are reproducible from the same inputs and rule version.
-   Suggestions require user confirmation before creating or changing
    business records.
-   The UI explains the reasons behind rules-based recommendations.
-   No paid AI API key, provider, or external data transfer is
    introduced without approval.

------------------------------------------------------------------------

## 18. Module 15 --- Templates, Configuration, and Workflow Administration

### 18.1 Purpose

Let authorized administrators configure reusable work patterns without
hardcoding every workflow.

### 18.2 Functional requirements

-   Manage task and project templates.
-   Manage supported task workflow/status configuration where the
    architecture allows it.
-   Configure priority labels only if required; the baseline priorities
    remain Low, Medium, High, and Urgent.
-   Configure meeting templates for:
    -   Daily/weekly stand-up.
    -   Sprint planning, review, and retrospective.
    -   One-to-one.
    -   Project review.
    -   Department review.
    -   Board/management meeting.
-   Configure working schedules, capacity assumptions, reminder
    thresholds, and escalation rules if required.
-   Validate configuration changes and prevent deleting values
    referenced by existing records; use deactivation where appropriate.
-   Record who changed critical configuration and when.

### 18.3 Acceptance criteria

-   Configuration is permission-protected.
-   Existing records remain valid after a configuration value is
    deactivated.
-   Template-based creation produces editable drafts and does not
    silently publish/approve records.
-   Configuration changes are audited.

------------------------------------------------------------------------

## 19. Module 16 --- Security, Audit, Retention, and Administration

### 19.1 Functional requirements

-   Reuse the existing authentication and role/permission
    infrastructure.
-   Apply organizational scope checks consistently to all endpoints and
    background jobs.
-   Audit sensitive changes to assignments, workflows, project
    membership, approvals, minutes, decisions, room bookings, and time
    entries.
-   Define soft-delete/archive behavior per entity rather than applying
    blanket deletion.
-   Define retention and purge rules for confidential meeting records,
    attachments, activity logs, and time records before implementing
    automated purges.
-   Validate uploads, request payloads, sorting fields, filters, and
    bulk action IDs.
-   Use transactions for multi-record state changes.
-   Avoid exposing internal notes, raw logs, secrets, or private storage
    paths in API responses.
-   Ensure queue jobs re-check record existence and
    authorization-relevant conditions at execution time.

### 19.2 Acceptance criteria

-   Unauthorized access is tested for list, show, update,
    delete/archive, export, and attachment endpoints.
-   Sensitive state transitions are audited.
-   Background jobs handle deleted, archived, or newly inaccessible
    records safely.
-   No destructive retention job is introduced without an approved
    retention policy.

------------------------------------------------------------------------

## 20. Cross-Module Business Rules

1.  **Single source of truth:** task execution state belongs to the
    task; meeting commitments belong to meeting action items;
    relationships connect them without merging their lifecycles.
2.  **Authorization first:** scope records before returning data or
    aggregating reports.
3.  **History preservation:** reopening, reassignment, rescheduling,
    approval revisions, and deferrals must preserve meaningful history.
4.  **Idempotency:** recurring generation, reminders, action-to-task
    conversion, and retryable background jobs must be safe to repeat.
5.  **Concurrency safety:** room/resource booking and other exclusive
    operations must remain correct under simultaneous requests.
6.  **No silent data loss:** archive or deactivate referenced records
    instead of destructive deletion unless a policy explicitly permits
    deletion.
7.  **Consistent API validation:** the server is authoritative for
    workflow transitions, date constraints, access checks, and business
    rules.
8.  **Metric transparency:** derived values must have documented
    formulas and exclusions.
9.  **Timezone consistency:** store timestamps consistently and render
    them in the appropriate user/meeting timezone.
10. **Incremental delivery:** each module should have a clear scope,
    tests, and reviewable Git diff.

------------------------------------------------------------------------

## 21. Suggested Delivery Phases

These phases are a suggested order, not permission to implement all
modules at once.

### Phase 0 --- Repository audit and technical foundation

-   Inspect Git state, `CLAUDE.md`, existing modules, auth, permissions,
    organizational scopes, CRUD patterns, frontend conventions, and test
    setup.
-   Confirm which existing utilities can be reused.
-   Do not change files during the audit-only stage.
-   Identify any blockers before implementation.

### Phase 1 --- Core work management

-   Task and subtask management.
-   Project and milestone management.
-   Work views, filters, and search.
-   Collaboration and audit history.

### Phase 2 --- Execution tracking

-   Time tracking and timesheets.
-   Notifications and reminders.
-   Operational reporting and analytics.

### Phase 3 --- Meeting lifecycle

-   Meeting scheduling and participants.
-   Room/resource booking.
-   Agenda and preparation.
-   Minutes, decisions, and action items.
-   Action-item-to-task conversion.
-   Follow-up and meeting analytics.

### Phase 4 --- Rules-based intelligence and administration

-   Task templates and workflow administration.
-   Rules-based risk detection, scheduling, workload recommendations,
    and structured summaries.
-   Further reporting and optimization based on real usage.

### Phase 5 --- Later options

-   Mobile app.
-   Calendar/email/video integrations.
-   Optional local LLM evaluation.
-   Advanced reporting or scheduled exports.
-   Transcription features only with consent, retention, and privacy
    requirements approved.

------------------------------------------------------------------------

## 22. Definition of Done for Every Module

A module is not complete merely because its UI renders or CRUD endpoints
respond.

-   [ ] Requirements and out-of-scope items are clear.
-   [ ] Existing boilerplate patterns have been inspected and reused.
-   [ ] Database design includes appropriate foreign keys, indexes, and
    integrity safeguards.
-   [ ] Requests validate all relevant inputs.
-   [ ] Services enforce business rules and use transactions where
    needed.
-   [ ] Controllers remain thin and resources follow existing response
    conventions.
-   [ ] Permission seeding, middleware, and organization scopes are
    implemented.
-   [ ] Frontend pages, stores, navigation, and permission mappings
    follow existing conventions.
-   [ ] Loading, empty, validation, error, and unauthorized states are
    handled.
-   [ ] Pest tests cover success, validation, authorization, scope
    isolation, and important edge cases.
-   [ ] SQLite compatibility is preserved where required by the existing
    test suite.
-   [ ] Run relevant tests and the full suite when feasible.
-   [ ] Run Pint for changed PHP files and frontend lint/build for
    changed frontend code.
-   [ ] Review `git diff` and `git status`; protect unrelated user
    changes.
-   [ ] Create a focused commit only when appropriate and authorized by
    the current workflow.
-   [ ] Report files changed, behavior delivered, tests run, results,
    known limitations, and the next recommended increment.

------------------------------------------------------------------------

## 23. Git and Change-Control Requirements

-   Inspect `git status`, current branch, and recent history before
    editing.
-   Preserve uncommitted work; never overwrite unrelated changes.
-   Use focused feature branches/commits when appropriate.
-   Never run destructive reset/clean commands, rewrite history, or push
    to a remote without explicit permission.
-   Do not commit `.env`, credentials, access tokens, private keys, or
    generated secrets.
-   Review the complete diff before a commit.
-   Do not claim a test, build, migration, or commit succeeded unless it
    actually ran and succeeded.
-   If the working tree already contains user changes, identify them and
    avoid mixing them into the module commit.

------------------------------------------------------------------------

## 24. Claude Code Implementation Protocol

For each module specification supplied by the product owner:

1.  **Scope:** identify the requested module, explicit exclusions, and
    dependencies.
2.  **Targeted audit:** inspect only the relevant existing code, sibling
    modules, permissions, schema, tests, and frontend patterns.
3.  **Plan:** propose a small implementation sequence and identify
    material risks.
4.  **Implement incrementally:** make the smallest coherent change; do
    not invent speculative abstractions.
5.  **Verify:** run targeted tests, relevant full tests where feasible,
    Pint, lint, and build as applicable.
6.  **Review:** inspect `git diff`, permissions, data scopes, migration
    compatibility, and regressions.
7.  **Checkpoint:** create a focused Git commit only if allowed by the
    current instruction.
8.  **Report:** summarize implementation, tests/results, files changed,
    limitations, and the next step.

### Token-efficiency rules

-   Do not re-read the entire repository or this document for every
    small task.
-   Read the root `CLAUDE.md` and relevant installed skill instructions
    as needed.
-   Inspect only files needed for the current increment and their
    closest established examples.
-   Do not print large directory trees or entire files unless necessary.
-   Avoid dependencies and architecture layers without a demonstrated
    need.
-   Do not implement future phases while working on the current module.
-   Ask a question only when an unresolved decision blocks safe
    implementation; otherwise state a reasonable, reversible assumption.
-   Never weaken or delete tests simply to make a change pass.

------------------------------------------------------------------------

## 25. Specification Precedence

When instructions conflict, apply this order:

1.  The product owner's latest explicit instruction.
2.  The repository's `CLAUDE.md` and established technical constraints.
3.  This functional specification and any later module-specific
    clarification.
4.  Existing repository conventions.
5.  General implementation preferences.

If a conflict could cause data loss, security exposure, a breaking API
change, or a major architectural decision, stop and ask before
proceeding.

------------------------------------------------------------------------

## 26. Out of Scope Unless Explicitly Approved

-   Mobile application in the initial delivery.
-   Paid AI APIs or external AI data processing.
-   New third-party packages or starter kits.
-   Microservices, CQRS, event sourcing, repository layers, or other
    large architectural changes without demonstrated need.
-   Automatic task reassignment or automatic approval/publishing without
    user confirmation.
-   Accounting-grade budgeting, payroll, or financial reporting.
-   External calendar/email/video integrations before provider and
    credential decisions.
-   Meeting recording/transcription without explicit consent, privacy,
    security, and retention rules.
-   Automated permanent deletion without an approved retention policy.

------------------------------------------------------------------------

## 27. Initial Instruction

Start with **Phase 0: Repository audit only**. Inspect the existing
repository, Git state, backend and frontend conventions, authentication,
permissions, organization scopes, reference CRUD module, and test setup.
Report what can be reused, gaps, risks, and a recommended implementation
sequence. Do not edit files, install dependencies, run migrations,
change configuration, or commit during this audit-only stage. Wait for
the product owner to provide the first module-specific implementation
request.
