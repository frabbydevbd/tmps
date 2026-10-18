export default [
  {
    heading: "Dashboard & Report",
  },
  {
    title: "Dashboard",
    icon: { icon: "tabler-chart-histogram" },
    children: [
      {
        title: "Dashboard",
        to: { name: "root" },
      },
    ],
  },
  {
    heading: "Work Management",
    permission: ["project", "task", "taskTemplate"],
  },
  {
    title: "Projects",
    icon: { icon: "tabler-briefcase" },
    to: { name: "project-project" },
    permission: "project",
  },
  {
    title: "Tasks",
    icon: { icon: "tabler-checklist" },
    to: { name: "task-task" },
    permission: "task",
  },
  {
    title: "Task Templates",
    icon: { icon: "tabler-template" },
    to: { name: "task-task-template" },
    permission: "taskTemplate",
  },
  {
    heading: "Employee",
    permission: ["employee"],
  },
  {
    title: "Employee",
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
    title: "Company",
    icon: { icon: "tabler-building" },
    to: { name: "organization-company" },
    permission: "company",
  },
  {
    title: "Branch",
    icon: { icon: "tabler-building-store" },
    to: { name: "organization-branch" },
    permission: "branch",
  },
  {
    title: "Department",
    icon: { icon: "tabler-sitemap" },
    children: [
      {
        title: "Department",
        to: { name: "organization-department" },
        permission: "department",
      },
    ],
  },
  {
    title: "Team",
    icon: { icon: "tabler-users-group" },
    children: [
      {
        title: "Team",
        to: { name: "organization-team" },
        permission: "team",
      },
    ],
  },
  {
    title: "Designation",
    icon: { icon: "tabler-id-badge-2" },
    children: [
      {
        title: "Designation",
        to: { name: "organization-designation" },
        permission: "designation",
      },
    ],
  },
  {
    heading: "Configarations",
    permission: ["role", "gender", "taskStatus"],
  },
  {
    title: "Setting",
    icon: { icon: "tabler-settings" },
    children: [
      {
        title: "Role",
        to: { name: "setting-role" },
        permission: "role",
      },
      {
        title: "Gender",
        to: { name: "configuration-gender" },
        permission: "gender",
      },
      {
        title: "Task Status",
        to: { name: "task-task-status" },
        permission: "taskStatus",
      },
      {
        title: "Security",
        to: { name: "setting-security" },
      },
    ],
  },
];
