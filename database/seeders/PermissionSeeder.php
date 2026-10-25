<?php

namespace Database\Seeders;

use App\Models\Authorization\Permission;
use App\Models\Authorization\PermissionGroup;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $companyManage = PermissionGroup::updateOrCreate([
            'name' => 'Company Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $companyManage->id,
            'name' => 'Access All Company',
            'slug' => 'all.company.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $companyManage->id,
            'name' => 'Access Company',
            'slug' => 'company.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $companyManage->id,
            'name' => 'Create Company',
            'slug' => 'company.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $companyManage->id,
            'name' => 'Edit Company',
            'slug' => 'company.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $companyManage->id,
            'name' => 'Destroy Company',
            'slug' => 'company.destroy',
        ]);

        $branchManage = PermissionGroup::updateOrCreate([
            'name' => 'Branch Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $branchManage->id,
            'name' => 'Access All Branch',
            'slug' => 'all.branch.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $branchManage->id,
            'name' => 'Access Branch',
            'slug' => 'branch.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $branchManage->id,
            'name' => 'Create Branch',
            'slug' => 'branch.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $branchManage->id,
            'name' => 'Edit Branch',
            'slug' => 'branch.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $branchManage->id,
            'name' => 'Destroy Branch',
            'slug' => 'branch.destroy',
        ]);

        $departmentManage = PermissionGroup::updateOrCreate([
            'name' => 'Department Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $departmentManage->id,
            'name' => 'Access All Department',
            'slug' => 'all.department.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $departmentManage->id,
            'name' => 'Access Department',
            'slug' => 'department.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $departmentManage->id,
            'name' => 'Create Department',
            'slug' => 'department.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $departmentManage->id,
            'name' => 'Edit Department',
            'slug' => 'department.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $departmentManage->id,
            'name' => 'Destroy Department',
            'slug' => 'department.destroy',
        ]);

        $teamManage = PermissionGroup::updateOrCreate([
            'name' => 'Team Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $teamManage->id,
            'name' => 'Access All Team',
            'slug' => 'all.team.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $teamManage->id,
            'name' => 'Access Team',
            'slug' => 'team.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $teamManage->id,
            'name' => 'Create Team',
            'slug' => 'team.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $teamManage->id,
            'name' => 'Edit Team',
            'slug' => 'team.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $teamManage->id,
            'name' => 'Destroy Team',
            'slug' => 'team.destroy',
        ]);

        $designationManage = PermissionGroup::updateOrCreate([
            'name' => 'Designation Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $designationManage->id,
            'name' => 'Access Designation',
            'slug' => 'designation.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $designationManage->id,
            'name' => 'Create Designation',
            'slug' => 'designation.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $designationManage->id,
            'name' => 'Edit Designation',
            'slug' => 'designation.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $designationManage->id,
            'name' => 'Destroy Designation',
            'slug' => 'designation.destroy',
        ]);

        $rolesManage = PermissionGroup::updateOrCreate([
            'name' => 'Roles Manage',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $rolesManage->id,
            'name' => 'Access All Roles',
            'slug' => 'all.role.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $rolesManage->id,
            'name' => 'Access Roles',
            'slug' => 'role.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $rolesManage->id,
            'name' => 'Create Roles',
            'slug' => 'role.create',
        ]);
        Permission::updateOrCreate([
            'permission_group_id' => $rolesManage->id,
            'name' => 'Edit Roles',
            'slug' => 'role.edit',
        ]);
        Permission::updateOrCreate([
            'permission_group_id' => $rolesManage->id,
            'name' => 'Destroy Roles',
            'slug' => 'role.destroy',
        ]);

        $genderManage = PermissionGroup::updateOrCreate([
            'name' => 'Gender Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $genderManage->id,
            'name' => 'Access Gender',
            'slug' => 'gender.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $genderManage->id,
            'name' => 'Create Gender',
            'slug' => 'gender.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $genderManage->id,
            'name' => 'Edit Gender',
            'slug' => 'gender.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $genderManage->id,
            'name' => 'Destroy Gender',
            'slug' => 'gender.destroy',
        ]);

        $employeeManage = PermissionGroup::updateOrCreate([
            'name' => 'Employee Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $employeeManage->id,
            'name' => 'Access All Employee',
            'slug' => 'all.employee.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $employeeManage->id,
            'name' => 'Access Employee',
            'slug' => 'employee.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $employeeManage->id,
            'name' => 'Create Employee',
            'slug' => 'employee.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $employeeManage->id,
            'name' => 'Edit Employee',
            'slug' => 'employee.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $employeeManage->id,
            'name' => 'Destroy Employee',
            'slug' => 'employee.destroy',
        ]);

        $taskManage = PermissionGroup::updateOrCreate([
            'name' => 'Task Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskManage->id,
            'name' => 'Access All Task',
            'slug' => 'all.task.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskManage->id,
            'name' => 'Access Task',
            'slug' => 'task.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskManage->id,
            'name' => 'Create Task',
            'slug' => 'task.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskManage->id,
            'name' => 'Edit Task',
            'slug' => 'task.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskManage->id,
            'name' => 'Archive Task',
            'slug' => 'task.destroy',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskManage->id,
            'name' => 'Share Task Views',
            'slug' => 'task-view.share',
        ]);

        $projectManage = PermissionGroup::updateOrCreate([
            'name' => 'Project Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $projectManage->id,
            'name' => 'Access All Project',
            'slug' => 'all.project.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $projectManage->id,
            'name' => 'Access Project',
            'slug' => 'project.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $projectManage->id,
            'name' => 'Create Project',
            'slug' => 'project.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $projectManage->id,
            'name' => 'Edit Project',
            'slug' => 'project.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $projectManage->id,
            'name' => 'Archive Project',
            'slug' => 'project.destroy',
        ]);

        $projectBudget = PermissionGroup::updateOrCreate([
            'name' => 'Project Budget',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $projectBudget->id,
            'name' => 'See Project Budgets and Costs',
            'slug' => 'project-budget.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $projectBudget->id,
            'name' => 'Manage Project Budgets and Costs',
            'slug' => 'project-budget.edit',
        ]);

        $projectTemplateManage = PermissionGroup::updateOrCreate([
            'name' => 'Project Template Management',
        ]);

        foreach (['access' => 'Access', 'create' => 'Create', 'edit' => 'Edit', 'destroy' => 'Destroy'] as $action => $label) {
            Permission::updateOrCreate([
                'permission_group_id' => $projectTemplateManage->id,
                'name' => "{$label} Project Template",
                'slug' => "project-template.{$action}",
            ]);
        }

        $taskStatusManage = PermissionGroup::updateOrCreate([
            'name' => 'Task Status Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskStatusManage->id,
            'name' => 'Access Task Status',
            'slug' => 'task-status.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskStatusManage->id,
            'name' => 'Create Task Status',
            'slug' => 'task-status.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskStatusManage->id,
            'name' => 'Edit Task Status',
            'slug' => 'task-status.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskStatusManage->id,
            'name' => 'Destroy Task Status',
            'slug' => 'task-status.destroy',
        ]);

        $taskTemplateManage = PermissionGroup::updateOrCreate([
            'name' => 'Task Template Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskTemplateManage->id,
            'name' => 'Access Task Template',
            'slug' => 'task-template.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskTemplateManage->id,
            'name' => 'Create Task Template',
            'slug' => 'task-template.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskTemplateManage->id,
            'name' => 'Edit Task Template',
            'slug' => 'task-template.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskTemplateManage->id,
            'name' => 'Destroy Task Template',
            'slug' => 'task-template.destroy',
        ]);

        $taskCustomFieldManage = PermissionGroup::updateOrCreate([
            'name' => 'Task Custom Field Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskCustomFieldManage->id,
            'name' => 'Access Task Custom Fields',
            'slug' => 'task-custom-field.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskCustomFieldManage->id,
            'name' => 'Create Task Custom Field',
            'slug' => 'task-custom-field.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskCustomFieldManage->id,
            'name' => 'Edit Task Custom Field',
            'slug' => 'task-custom-field.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $taskCustomFieldManage->id,
            'name' => 'Destroy Task Custom Field',
            'slug' => 'task-custom-field.destroy',
        ]);

        $reports = PermissionGroup::updateOrCreate([
            'name' => 'Reports',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $reports->id,
            'name' => 'View and Export Reports',
            'slug' => 'report.access',
        ]);

        $workloadManage = PermissionGroup::updateOrCreate([
            'name' => 'Workload Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $workloadManage->id,
            'name' => 'Access Team Workload',
            'slug' => 'workload.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $workloadManage->id,
            'name' => 'Manage Capacity',
            'slug' => 'workload.edit',
        ]);

        $timeTracking = PermissionGroup::updateOrCreate([
            'name' => 'Time Tracking',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $timeTracking->id,
            'name' => 'Access Own Time Entries',
            'slug' => 'time-entry.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $timeTracking->id,
            'name' => 'Log Time',
            'slug' => 'time-entry.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $timeTracking->id,
            'name' => 'Edit Own Time Entries',
            'slug' => 'time-entry.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $timeTracking->id,
            'name' => 'Delete Own Time Entries',
            'slug' => 'time-entry.destroy',
        ]);

        foreach ([
            'timesheet.approve' => 'Approve Timesheets of People I Supervise',
            'all.timesheet.access' => 'Approve Any Timesheet in My Companies',
            'timesheet.lock' => 'Lock Time Periods',
        ] as $slug => $name) {
            Permission::updateOrCreate([
                'permission_group_id' => $timeTracking->id,
                'name' => $name,
                'slug' => $slug,
            ]);
        }

        $meetingManage = PermissionGroup::updateOrCreate([
            'name' => 'Meeting Management',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $meetingManage->id,
            'name' => 'Access All Meetings',
            'slug' => 'all.meeting.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $meetingManage->id,
            'name' => 'Access Meeting',
            'slug' => 'meeting.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $meetingManage->id,
            'name' => 'Schedule Meeting',
            'slug' => 'meeting.create',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $meetingManage->id,
            'name' => 'Edit Meeting',
            'slug' => 'meeting.edit',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $meetingManage->id,
            'name' => 'Cancel Meeting',
            'slug' => 'meeting.destroy',
        ]);

        $integrationManage = PermissionGroup::updateOrCreate([
            'name' => 'Integration Settings',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $integrationManage->id,
            'name' => 'View Integration Settings',
            'slug' => 'integration.access',
        ]);

        Permission::updateOrCreate([
            'permission_group_id' => $integrationManage->id,
            'name' => 'Edit and Test Integration Credentials',
            'slug' => 'integration.edit',
        ]);
    }
}
