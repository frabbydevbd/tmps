export default [
  {
    heading: "Overview",
  },
  {
    title: "Dashboard",
    icon: { icon: "tabler-layout-dashboard" },
    to: { name: "root" },
  },
  {
    title: "My Work",
    icon: { icon: "tabler-checkbox" },
    to: { name: "my-work" },
    permission: "task",
  },
  {
    heading: "Work Management",
    permission: ["project", "task", "meeting", "taskTemplate", "workload", "timesheet", "report"],
  },
  {
    title: "Projects",
    icon: { icon: "tabler-folder" },
    to: { name: "project-project" },
    permission: "project",
  },
  {
    title: "Portfolio",
    icon: { icon: "tabler-chart-dots-3" },
    to: { name: "project-portfolio" },
    permission: "project",
  },
  {
    title: "Tasks",
    icon: { icon: "tabler-list-check" },
    to: { name: "task-task" },
    permission: "task",
  },
  {
    title: "Meetings",
    icon: { icon: "tabler-calendar-event" },
    to: { name: "meeting-meeting" },
    permission: "meeting",
  },
  {
    title: "Decision Log",
    icon: { icon: "tabler-gavel" },
    to: { name: "meeting-decisions" },
    permission: "meeting",
  },
  {
    title: "Team Workload",
    icon: { icon: "tabler-chart-bar" },
    to: { name: "workload-workload" },
    permission: "workload",
  },
  {
    title: "Risks",
    icon: { icon: "tabler-alert-triangle" },
    to: { name: "insights-risks" },
    permission: "task",
  },
  {
    title: "Timesheet Approvals",
    icon: { icon: "tabler-clock-check" },
    to: { name: "time-tracking-approvals" },
    permission: "timesheet",
  },
  {
    title: "Reports",
    icon: { icon: "tabler-report-analytics" },
    to: { name: "report" },
    permission: "report",
  },
  {
    title: "Task Templates",
    icon: { icon: "tabler-template" },
    to: { name: "task-task-template" },
    permission: "taskTemplate",
  },
  {
    title: "Project Templates",
    icon: { icon: "tabler-layout-board-split" },
    to: { name: "project-project-template" },
    permission: "projectTemplate",
  },
  {
    heading: "People",
    permission: ["employee"],
  },
  {
    title: "Employees",
    icon: { icon: "tabler-users" },
    to: { name: "employee-employee" },
    permission: "employee",
  },
  {
    heading: "Organization",
    permission: [
      "company",
      "branch",
      "department",
      "team",
      "designation",
    ],
  },
  {
    title: "Companies",
    icon: { icon: "tabler-building" },
    to: { name: "organization-company" },
    permission: "company",
  },
  {
    title: "Branches",
    icon: { icon: "tabler-building-store" },
    to: { name: "organization-branch" },
    permission: "branch",
  },
  {
    title: "Departments",
    icon: { icon: "tabler-sitemap" },
    to: { name: "organization-department" },
    permission: "department",
  },
  {
    title: "Teams",
    icon: { icon: "tabler-users-group" },
    to: { name: "organization-team" },
    permission: "team",
  },
  {
    title: "Designations",
    icon: { icon: "tabler-id-badge-2" },
    to: { name: "organization-designation" },
    permission: "designation",
  },
  {
    heading: "Settings",
    permission: ["role", "gender", "taskStatus", "taskCustomField", "timeLock", "integration"],
  },
  {
    title: "Settings",
    icon: { icon: "tabler-settings" },
    children: [
      {
        title: "Roles",
        to: { name: "setting-role" },
        permission: "role",
      },
      {
        title: "Genders",
        to: { name: "configuration-gender" },
        permission: "gender",
      },
      {
        title: "Task Statuses",
        to: { name: "task-task-status" },
        permission: "taskStatus",
      },
      {
        title: "Task Fields",
        to: { name: "task-task-custom-field" },
        permission: "taskCustomField",
      },
      {
        title: "Time Locks",
        to: { name: "time-tracking-locks" },
        permission: "timeLock",
      },
      {
        title: "Integrations",
        to: { name: "setting-integrations" },
        permission: "integration",
      },
      {
        title: "Security",
        to: { name: "setting-security" },
      },
    ],
  },
];
