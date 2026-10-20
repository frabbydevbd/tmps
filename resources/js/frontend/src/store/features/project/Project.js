import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";
import Swal from "sweetalert2";

const api = new ApiCrud({
  page: 1,
  paginate: 25,
  search_data: "",
  status: null,
  manager_id: null,
  department_id: null,
  involvement: null,
  archived: null,
  sort_by: null,
  sort_direction: null,
});

export const PROJECT_STATUSES = [
  { value: "planning", title: "Planning", color: "secondary", icon: "tabler-pencil" },
  { value: "active", title: "Active", color: "primary", icon: "tabler-player-play" },
  { value: "on_hold", title: "On hold", color: "warning", icon: "tabler-player-pause" },
  { value: "completed", title: "Completed", color: "success", icon: "tabler-circle-check" },
  { value: "cancelled", title: "Cancelled", color: "error", icon: "tabler-circle-x" },
];

export const projectStatus = (value) =>
  PROJECT_STATUSES.find((status) => status.value === value) ?? PROJECT_STATUSES[0];

const CLOSED = ["completed", "cancelled"];

const emptyForm = {
  id: null,
  name: null,
  description: null,
  manager_id: null,
  member_ids: [],
  planned_start_date: null,
  planned_end_date: null,
  template_id: null,
  request_id: null,
  lock_version: 0,
};

const toForm = (project) => ({
  id: project.id,
  name: project.name,
  description: project.description ?? null,
  manager_id: project.manager_id,
  member_ids: (project.members ?? []).map((member) => member.id),
  planned_start_date: project.planned_start_date,
  planned_end_date: project.planned_end_date,
  lock_version: project.lock_version,
});

const askReason = async (title, required) => {
  const result = await Swal.fire({
    title,
    input: "textarea",
    inputPlaceholder: required ? "Reason (required)" : "Reason (optional)",
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Confirm</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#3085d6",
    cancelButtonColor: "#d33",
    inputValidator: (value) => (required && !value?.trim() ? "Please enter a reason." : undefined),
  });

  return result.isConfirmed ? { reason: result.value?.trim() || null } : null;
};

const request = async (url, options = {}) => {
  try {
    return await $api(url, options);
  } catch (error) {
    const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
    errorAlert(firstError ?? error.data?.message ?? "An error occurred.");
    throw error;
  }
};

export const useProjectStore = defineStore("ProjectStore", {
  state: () => ({
    projects: {},
    project: null,
    activities: { data: [], meta: null },
    milestones: [],
    isMilestonesLoading: false,
    deliverables: [],
    templateOptions: [],
    knownEmployees: [],
    isDialogVisible: false,
    isLoading: false,
    isProjectLoading: false,
    search: api.search,
    form: api.form({ ...emptyForm }),
  }),

  getters: {
    dialog: (state) => state.isDialogVisible,
    getProjects: (state) => state.projects,
  },

  actions: {
    async get(isMethod) {
      this.isLoading = true;
      api
        .all("/project/project", this.projects, isMethod)
        .then(({ data }) => {
          this.projects = data;
        })
        .finally(() => {
          this.isLoading = false;
        });
    },

    async fetchProject(id) {
      this.isProjectLoading = true;
      try {
        const { data } = await api.show(`/project/project/${id}`, { errorHide: true });
        this.project = data.data;
      } catch (error) {
        this.project = null;
        throw error;
      } finally {
        this.isProjectLoading = false;
      }
    },

    async fetchActivities(id) {
      const { data } = await api.get(`/project/project/${id}/activities`, { paginate: 50 });
      this.activities = data;
    },

    async loadMoreActivities(id) {
      const page = (this.activities.meta?.current_page ?? 1) + 1;
      const { data } = await api.get(`/project/project/${id}/activities`, { paginate: 50, page });
      this.activities = { ...data, data: [...this.activities.data, ...data.data] };
    },

    async refreshProject() {
      if (!this.project) return;
      await this.fetchProject(this.project.id);
      await this.fetchActivities(this.project.id);
    },

    async fetchMilestones(projectId) {
      this.isMilestonesLoading = true;
      try {
        const { data } = await api.get(`/project/project/${projectId}/milestones`);
        this.milestones = data.data;
      } finally {
        this.isMilestonesLoading = false;
      }
    },

    /** Add, change or remove a milestone, then refresh the counts that depend on it. */
    async saveMilestone(projectId, milestone, body) {
      const response = await request(
        milestone ? `/project/project/${projectId}/milestones/${milestone.id}` : `/project/project/${projectId}/milestones`,
        { method: milestone ? "PUT" : "POST", body },
      );
      succesAlert(response.message);
      await this.afterMilestoneChange(projectId);

      return response.data;
    },

    async removeMilestone(projectId, milestone) {
      const linked = milestone.task_stats?.total ?? 0;
      const result = await Swal.fire({
        title: `Remove “${milestone.name}”?`,
        text: linked
          ? `Its ${linked} task${linked === 1 ? " stays" : "s stay"} in the project without a milestone.`
          : "It has no tasks.",
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "<span style='color: #ffffff'>Remove</span>",
        cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
        confirmButtonColor: "#d33",
        cancelButtonColor: "#3085d6",
      });
      if (!result.isConfirmed) return;

      const response = await request(`/project/project/${projectId}/milestones/${milestone.id}`, { method: "DELETE" });
      succesAlert(response.message);
      await this.afterMilestoneChange(projectId);
    },

    async fetchDeliverables(projectId) {
      const { data } = await api.get(`/project/project/${projectId}/deliverables`);
      this.deliverables = data.data;
    },

    async saveDeliverable(projectId, deliverable, body) {
      const response = await request(
        deliverable ? `/project/project/${projectId}/deliverables/${deliverable.id}` : `/project/project/${projectId}/deliverables`,
        { method: deliverable ? "PUT" : "POST", body },
      );
      succesAlert(response.message);
      await this.afterDeliverableChange(projectId);

      return response.data;
    },

    /** Rejecting and reopening an accepted deliverable ask why. */
    async moveDeliverable(projectId, deliverable, status) {
      let body = { status };
      if (status === "rejected" || deliverable.status.value === "accepted") {
        const answer = await askReason(status === "rejected" ? "What needs to change?" : "Why reopen this deliverable?", true);
        if (!answer) return;
        body = { status, note: answer.reason };
      }
      const response = await request(`/project/project/${projectId}/deliverables/${deliverable.id}/status`, { method: "POST", body });
      succesAlert(response.message);
      await this.afterDeliverableChange(projectId);
    },

    async removeDeliverable(projectId, deliverable) {
      const result = await Swal.fire({
        title: `Remove “${deliverable.name}”?`,
        icon: "warning",
        showCancelButton: true,
        confirmButtonText: "<span style='color: #ffffff'>Remove</span>",
        cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
        confirmButtonColor: "#d33",
        cancelButtonColor: "#3085d6",
      });
      if (!result.isConfirmed) return;
      const response = await request(`/project/project/${projectId}/deliverables/${deliverable.id}`, { method: "DELETE" });
      succesAlert(response.message);
      await this.afterDeliverableChange(projectId);
    },

    async afterDeliverableChange(projectId) {
      await this.fetchDeliverables(projectId);
      if (this.project?.id === projectId) {
        await this.fetchProject(projectId);
        await this.fetchActivities(projectId);
      }
    },

    async afterMilestoneChange(projectId) {
      await this.fetchMilestones(projectId);
      if (this.project?.id === projectId) {
        await this.fetchProject(projectId);
        await this.fetchActivities(projectId);
      }
    },

    create() {
      this.form.reset();
      this.form.request_id = crypto.randomUUID?.() ?? String(Date.now());
      this.knownEmployees = [];
      this.isDialogVisible = true;
      this.fetchTemplateOptions();
    },

    async fetchTemplateOptions() {
      try {
        const { data } = await api.get("/project/active/project-templates");
        this.templateOptions = data.data;
      } catch {
        this.templateOptions = [];
      }
    },

    edit(project) {
      this.form.reset();
      this.form.fill(toForm(project));
      this.knownEmployees = [project.manager, ...(project.members ?? [])].filter(Boolean);
      this.isDialogVisible = true;
    },

    /** A chosen template builds the project with its plan; the end date comes from it. */
    store() {
      return this.form
        .post(this.form.template_id ? "/project/project/from-template" : "/project/project", { showMessage: true })
        .then(({ data }) => {
          this.closeDialog();
          this.get();

          return data.data;
        })
        .catch(() => null);
    },

    update() {
      return this.form
        .put(`/project/project/${this.form.id}`, { showMessage: true })
        .then(({ data }) => {
          this.closeDialog();
          this.afterChange(data.data);

          return data.data;
        })
        .catch((error) => {
          if (error?.status === 409) this.refreshProject();

          return null;
        });
    },

    /** Inline edit of a single field on the detail page. */
    async patch(project, changes) {
      try {
        const response = await $api(`/project/project/${project.id}`, {
          method: "PATCH",
          body: { ...changes, lock_version: project.lock_version },
        });
        this.afterChange(response.data);

        return response.data;
      } catch (error) {
        if (error.status === 409) {
          errorAlert("Someone else changed this project. The latest version is shown now.", "Project updated elsewhere");
          await this.refreshProject();
        } else {
          const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
          errorAlert(firstError ?? error.data?.message ?? "Could not save the change.");
        }
        throw error;
      }
    },

    async changeStatus(project, status) {
      const isReopening = CLOSED.includes(project.status?.value) && !CLOSED.includes(status.value);
      let body = { status: status.value };
      if (status.value === "cancelled" || isReopening) {
        const answer = await askReason(isReopening ? "Why reopen this project?" : "Why cancel this project?", true);
        if (!answer) return;
        body = { ...body, ...answer };
      }

      const response = await request(`/project/project/${project.id}/status`, { method: "POST", body });
      succesAlert(response.message);
      this.afterChange(response.data);
    },

    async archive(project) {
      const answer = await askReason(`Archive ${project.code}?`, false);
      if (!answer) return;

      const response = await request(`/project/project/${project.id}`, { method: "DELETE", body: answer });
      succesAlert(response.message);
      this.afterChange(response.data);
    },

    async restore(project) {
      const response = await request(`/project/project/${project.id}/restore`, { method: "POST" });
      succesAlert(response.message);
      this.afterChange(response.data);
    },

    /** Keep the open project and the list row in step with the server. */
    afterChange(project) {
      if (this.project?.id === project.id) {
        this.project = project;
        this.fetchActivities(project.id);
      }
      if (this.projects?.data) this.get();
    },

    resetFilters() {
      api.reset();
    },

    closeDialog() {
      this.isDialogVisible = false;
      this.form.reset();
      this.form.errors.clear();
    },
  },
});
