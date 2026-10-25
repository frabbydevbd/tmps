import { defineStore } from "pinia";

export const usePermissionStore = defineStore({
  id: "GetPermission",
  state: () => ({
    permissionsLoaded: false,
    permissions: {
      role: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      company: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      branch: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      department: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      team: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      designation: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      gender: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      employee: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      task: {
        access: false,
        create: false,
        edit: false,
        delete: false,
        shareView: false,
      },
      project: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      projectBudget: {
        access: false,
        edit: false,
      },
      projectTemplate: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      taskStatus: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      taskTemplate: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      taskCustomField: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      workload: {
        access: false,
        edit: false,
      },
      timeEntry: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      timesheet: {
        access: false,
        all: false,
      },
      timeLock: {
        access: false,
      },
      report: {
        access: false,
      },
      meeting: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
      integration: {
        access: false,
        create: false,
        edit: false,
        delete: false,
      },
    },
  }),

  getters: {
    getPermission: (state) => state.permissions,
    isPermissionsLoaded: (state) => state.permissionsLoaded,
  },

  actions: {
    async getPermissions() {
      try {
        const res = await $api("/permissions");

        const permissions = {
          role: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          company: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          branch: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          department: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          team: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          designation: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          gender: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          employee: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          task: {
            access: false,
            create: false,
            edit: false,
            delete: false,
            shareView: false,
          },
          project: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          projectBudget: {
            access: false,
            edit: false,
          },
          projectTemplate: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          taskStatus: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          taskTemplate: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          taskCustomField: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          workload: {
            access: false,
            edit: false,
          },
          timeEntry: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          timesheet: {
            access: false,
            all: false,
          },
          timeLock: {
            access: false,
          },
          report: {
            access: false,
          },
          meeting: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
          integration: {
            access: false,
            create: false,
            edit: false,
            delete: false,
          },
        };

        res.permissions.forEach((permission) => {
          if (permission.slug === "role.access") permissions.role.access = true;
          if (permission.slug === "role.create") permissions.role.create = true;
          if (permission.slug === "role.edit") permissions.role.edit = true;
          if (permission.slug === "role.destroy")
            permissions.role.delete = true;
          
          if (permission.slug === "company.access")
            permissions.company.access = true;
          if (permission.slug === "company.create")
            permissions.company.create = true;
          if (permission.slug === "company.edit")
            permissions.company.edit = true;
          if (permission.slug === "company.destroy")
            permissions.company.delete = true;
          if (permission.slug === "branch.access")
            permissions.branch.access = true;
          if (permission.slug === "branch.create")
            permissions.branch.create = true;
          if (permission.slug === "branch.edit") permissions.branch.edit = true;
          if (permission.slug === "branch.destroy")
            permissions.branch.delete = true;
          if (permission.slug === "department.access")
            permissions.department.access = true;
          if (permission.slug === "department.create")
            permissions.department.create = true;
          if (permission.slug === "department.edit")
            permissions.department.edit = true;
          if (permission.slug === "department.destroy")
            permissions.department.delete = true;
          if (permission.slug === "team.access") permissions.team.access = true;
          if (permission.slug === "team.create") permissions.team.create = true;
          if (permission.slug === "team.edit") permissions.team.edit = true;
          if (permission.slug === "team.destroy")
            permissions.team.delete = true;
          if (permission.slug === "designation.access")
            permissions.designation.access = true;
          if (permission.slug === "designation.create")
            permissions.designation.create = true;
          if (permission.slug === "designation.edit")
            permissions.designation.edit = true;
          if (permission.slug === "designation.destroy")
            permissions.designation.delete = true;
          if (permission.slug === "gender.access")
            permissions.gender.access = true;
          if (permission.slug === "gender.create")
            permissions.gender.create = true;
          if (permission.slug === "gender.edit")
            permissions.gender.edit = true;
          if (permission.slug === "gender.destroy")
            permissions.gender.delete = true;
          if (permission.slug === "employee.access")
            permissions.employee.access = true;
          if (permission.slug === "employee.create")
            permissions.employee.create = true;
          if (permission.slug === "employee.edit")
            permissions.employee.edit = true;
          if (permission.slug === "employee.destroy")
            permissions.employee.delete = true;
          if (permission.slug === "task.access") permissions.task.access = true;
          if (permission.slug === "task.create") permissions.task.create = true;
          if (permission.slug === "task.edit") permissions.task.edit = true;
          if (permission.slug === "task.destroy")
            permissions.task.delete = true;
          if (permission.slug === "task-view.share") permissions.task.shareView = true;
          if (permission.slug === "project.access") permissions.project.access = true;
          if (permission.slug === "project.create") permissions.project.create = true;
          if (permission.slug === "project.edit") permissions.project.edit = true;
          if (permission.slug === "project.destroy")
            permissions.project.delete = true;
          if (permission.slug === "project-budget.access") permissions.projectBudget.access = true;
          if (permission.slug === "project-budget.edit") permissions.projectBudget.edit = true;
          if (permission.slug === "project-template.access") permissions.projectTemplate.access = true;
          if (permission.slug === "project-template.create") permissions.projectTemplate.create = true;
          if (permission.slug === "project-template.edit") permissions.projectTemplate.edit = true;
          if (permission.slug === "project-template.destroy") permissions.projectTemplate.delete = true;
          if (permission.slug === "task-status.access")
            permissions.taskStatus.access = true;
          if (permission.slug === "task-status.create")
            permissions.taskStatus.create = true;
          if (permission.slug === "task-status.edit")
            permissions.taskStatus.edit = true;
          if (permission.slug === "task-status.destroy")
            permissions.taskStatus.delete = true;
          if (permission.slug === "task-template.access")
            permissions.taskTemplate.access = true;
          if (permission.slug === "task-template.create")
            permissions.taskTemplate.create = true;
          if (permission.slug === "task-template.edit")
            permissions.taskTemplate.edit = true;
          if (permission.slug === "task-template.destroy")
            permissions.taskTemplate.delete = true;
          if (permission.slug === "task-custom-field.access") permissions.taskCustomField.access = true;
          if (permission.slug === "task-custom-field.create") permissions.taskCustomField.create = true;
          if (permission.slug === "task-custom-field.edit") permissions.taskCustomField.edit = true;
          if (permission.slug === "task-custom-field.destroy") permissions.taskCustomField.delete = true;
          if (permission.slug === "workload.access") permissions.workload.access = true;
          if (permission.slug === "workload.edit") permissions.workload.edit = true;
          if (permission.slug === "time-entry.access") permissions.timeEntry.access = true;
          if (permission.slug === "time-entry.create") permissions.timeEntry.create = true;
          if (permission.slug === "time-entry.edit") permissions.timeEntry.edit = true;
          if (permission.slug === "time-entry.destroy") permissions.timeEntry.delete = true;
          // Approving needs the supervisor slug or the see-all one; either opens the approvals page.
          if (permission.slug === "timesheet.approve") permissions.timesheet.access = true;
          if (permission.slug === "all.timesheet.access") {
            permissions.timesheet.access = true;
            permissions.timesheet.all = true;
          }
          if (permission.slug === "timesheet.lock") permissions.timeLock.access = true;
          if (permission.slug === "report.access") permissions.report.access = true;
          if (permission.slug === "meeting.access") permissions.meeting.access = true;
          if (permission.slug === "meeting.create") permissions.meeting.create = true;
          if (permission.slug === "meeting.edit") permissions.meeting.edit = true;
          if (permission.slug === "meeting.destroy") permissions.meeting.delete = true;
          if (permission.slug === "integration.access") permissions.integration.access = true;
          if (permission.slug === "integration.edit") permissions.integration.edit = true;
        });

        this.permissions = permissions;
        this.permissionsLoaded = true;
      } catch (error) {
        console.error(error);
        this.permissionsLoaded = true;
      }
    },
  },
});
