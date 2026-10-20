<script setup>
// Section / page / item trail shown at the left of the top bar.
const route = useRoute();
const pageCrumb = currentPageCrumb();

const SECTIONS = [
  { prefix: "project-", section: "Work Management" },
  { prefix: "task-", section: "Work Management" },
  { prefix: "meeting-", section: "Work Management" },
  { prefix: "employee-", section: "People" },
  { prefix: "organization-", section: "Organization" },
  { prefix: "setting-", section: "Settings" },
  { prefix: "configuration-", section: "Settings" },
];

const PAGES = {
  "root": { title: "Dashboard" },
  "project-project": { title: "Projects" },
  "project-project-id": { title: "Projects", to: { name: "project-project" } },
  "task-task": { title: "Tasks" },
  "task-task-id": { title: "Tasks", to: { name: "task-task" } },
  "meeting-meeting": { title: "Meetings" },
  "meeting-meeting-id": { title: "Meetings", to: { name: "meeting-meeting" } },
  "task-task-template": { title: "Task Templates" },
  "task-task-status": { title: "Task Statuses" },
  "employee-employee": { title: "Employees" },
  "employee-employee-id": { title: "Employees", to: { name: "employee-employee" } },
  "organization-company": { title: "Companies" },
  "organization-branch": { title: "Branches" },
  "organization-department": { title: "Departments" },
  "organization-team": { title: "Teams" },
  "organization-designation": { title: "Designations" },
  "setting-role": { title: "Roles" },
  "setting-security": { title: "Security" },
  "configuration-gender": { title: "Genders" },
};

const crumbs = computed(() => {
  const name = String(route.name ?? "");
  const section = SECTIONS.find((item) => name.startsWith(item.prefix))?.section;
  const page = PAGES[name] ?? { title: String(route.meta?.title ?? "").replace(/^(HRM|CRM) - /, "") };
  const item = pageCrumb.value?.path === route.path ? pageCrumb.value : null;

  return [
    section ? { title: section } : null,
    { title: page.title, to: item ? page.to : null },
    item ? { title: item.label, meta: item.meta } : null,
  ].filter((crumb) => crumb?.title);
});
</script>

<template>
  <nav class="app-breadcrumb d-flex align-center gap-2 text-truncate" aria-label="Breadcrumb">
    <template v-for="(crumb, index) in crumbs" :key="index">
      <span v-if="index" class="crumb-sep">/</span>
      <RouterLink v-if="crumb.to" :to="crumb.to" class="crumb-link">{{ crumb.title }}</RouterLink>
      <span v-else :class="index === crumbs.length - 1 ? 'crumb-current' : 'crumb-link'">{{ crumb.title }}</span>
      <span v-if="crumb.meta" class="crumb-meta">{{ crumb.meta }}</span>
    </template>
  </nav>
</template>

<style scoped>
.app-breadcrumb {
  font-size: 13px;
  min-inline-size: 0;
}

.crumb-link {
  color: rgba(var(--v-theme-on-surface), 0.55);
}

a.crumb-link:hover {
  color: rgb(var(--v-theme-on-surface));
}

.crumb-sep {
  color: rgba(var(--v-theme-on-surface), 0.25);
}

.crumb-current {
  color: rgb(var(--v-theme-on-surface));
  font-weight: 600;
}

.crumb-meta {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-family: var(--font-mono);
  font-size: 11px;
}
</style>
