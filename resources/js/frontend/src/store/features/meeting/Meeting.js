import ApiCrud from "@/@core/utils/api/ApiCrud";
import { defineStore } from "pinia";
import Swal from "sweetalert2";
import { browserTimezone } from "@/views/pages/meeting/meeting/meetingDisplay.js";

const api = new ApiCrud({
  page: 1,
  paginate: 500,
  search_data: "",
  involvement: "mine",
  type: null,
  project_id: null,
  from: null,
  to: null,
  sort_direction: "asc",
  with_cancelled: null,
});

const request = async (url, options = {}) => {
  try {
    return await $api(url, options);
  } catch (error) {
    const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
    errorAlert(firstError ?? error.data?.message ?? "An error occurred.");
    throw error;
  }
};

/**
 * Ask which occurrences of a series a change applies to. Resolves to
 * "this", "following", "all" or null when dismissed.
 */
export const askSeriesScope = async (title, { allowAll = true } = {}) => {
  const result = await Swal.fire({
    title,
    input: "radio",
    inputOptions: {
      this: "This meeting",
      following: "This and following meetings",
      ...(allowAll ? { all: "All upcoming meetings in the series" } : {}),
    },
    inputValue: "this",
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Continue</span>",
    cancelButtonText: "<span style='color: #ffffff'>Back</span>",
    confirmButtonColor: "#3085d6",
    cancelButtonColor: "#d33",
  });

  return result.isConfirmed ? result.value : null;
};

const askReason = async (title, text) => {
  const result = await Swal.fire({
    title,
    text,
    input: "textarea",
    inputPlaceholder: "Reason (optional, shared with participants)",
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Confirm</span>",
    cancelButtonText: "<span style='color: #ffffff'>Back</span>",
    confirmButtonColor: "#d33",
    cancelButtonColor: "#3085d6",
  });

  return result.isConfirmed ? { reason: result.value?.trim() || null } : null;
};

export const useMeetingStore = defineStore("MeetingStore", {
  state: () => ({
    meetings: {},
    meeting: null,
    summary: null,
    requests: { waiting_for_me: [], my_requests: [] },
    activities: { data: [], meta: null },
    isLoading: false,
    isMeetingLoading: false,
    search: api.search,
    // The form drawer: null when closed, otherwise { meeting, defaults }.
    formContext: null,
  }),

  getters: {
    getMeetings: (state) => state.meetings,
  },

  actions: {
    async get() {
      this.isLoading = true;
      try {
        const { data } = await api.get("/meeting/meeting", { ...this.search });
        this.meetings = data;
      } finally {
        this.isLoading = false;
      }
    },

    async fetchSummary() {
      const response = await $api("/meeting/summary", { query: { timezone: browserTimezone } });
      this.summary = response.data;
    },

    async fetchMeeting(id) {
      this.isMeetingLoading = true;
      try {
        const response = await $api(`/meeting/meeting/${id}`);
        this.meeting = response.data;
      } catch (error) {
        this.meeting = null;
        throw error;
      } finally {
        this.isMeetingLoading = false;
      }
    },

    async fetchActivities(id) {
      const { data } = await api.get(`/meeting/meeting/${id}/activities`, { paginate: 50 });
      this.activities = data;
    },

    openForm(meeting = null, defaults = {}) {
      this.formContext = { meeting, defaults };
    },

    closeForm() {
      this.formContext = null;
    },

    /** Create or update; resolves to the saved meeting and any overlaps found. */
    async save(payload, meeting = null) {
      const response = meeting
        ? await $api(`/meeting/meeting/${meeting.id}`, { method: "PATCH", body: { ...payload, lock_version: meeting.lock_version } })
        : await $api("/meeting/meeting", { method: "POST", body: payload });
      this.afterChange(response.data);
      this.fetchSummary().catch(() => {});

      return response;
    },

    async previewConflicts(payload) {
      const response = await $api("/meeting/conflicts", { method: "POST", body: payload });

      return response.data;
    },

    /** How free each person is for a slot: meetings at that time and task load that day. */
    async fetchAvailability(payload) {
      const response = await $api("/meeting/availability", { method: "POST", body: payload });

      return response.data;
    },

    async patch(meeting, changes, { scope = "this", reason = null } = {}) {
      try {
        const response = await $api(`/meeting/meeting/${meeting.id}`, {
          method: "PATCH",
          body: { ...changes, scope, reason, lock_version: meeting.lock_version },
        });
        this.afterChange(response.data);

        return response.data;
      } catch (error) {
        if (error.status === 409) {
          errorAlert("Someone else changed this meeting. The latest version is shown now.", "Meeting updated elsewhere");
          await this.fetchMeeting(meeting.id);
        } else {
          const firstError = Object.values(error.data?.errors ?? {})[0]?.[0];
          errorAlert(firstError ?? error.data?.message ?? "Could not save the change.");
        }
        throw error;
      }
    },

    async cancel(meeting) {
      let scope = "this";
      // A request is withdrawn as a whole.
      if (meeting.series_id && meeting.status !== "requested") {
        scope = await askSeriesScope(`Cancel ${meeting.title}?`);
        if (!scope) return null;
      }
      const answer = await askReason(scope === "this" ? `Cancel ${meeting.title}?` : "Cancel these meetings?", "Participants are told. The meeting stays in history.");
      if (!answer) return null;

      const response = await request(`/meeting/meeting/${meeting.id}/cancel`, { method: "POST", body: { ...answer, scope } });
      succesAlert(response.message);
      this.afterChange(response.data);
      this.fetchSummary().catch(() => {});

      return response.data;
    },

    async respond(meeting, response, { askScope = true, note = null } = {}) {
      let scope = "this";
      // A request is answered once for the whole series.
      if (meeting.series_id && askScope && meeting.status !== "requested") {
        scope = await askSeriesScope("Reply for", { allowAll: false });
        if (!scope) return null;
      }
      const result = await request(`/meeting/meeting/${meeting.id}/rsvp`, { method: "POST", body: { response, scope, note } });
      this.afterChange(result.data);
      this.fetchSummary().catch(() => {});
      this.fetchRequests().catch(() => {});
      if (meeting.status === "requested" && result.data.status === "scheduled") succesAlert("Accepted. The meeting is confirmed and on your calendar.");
      else if (meeting.status === "requested" && result.data.status === "cancelled") succesAlert("Declined. The request is closed.");
      if (scope !== "this") this.get().catch(() => {});

      return result.data;
    },

    // Requests -----------------------------------------------------------------
    /** Open requests waiting for the user's answer, and their own requests. */
    async fetchRequests() {
      const response = await $api("/meeting/requests");
      this.requests = response.data;
    },

    /** Decline a request with a reason the organizer sees. */
    async declineRequest(meeting) {
      const answer = await askReason(`Decline ${meeting.title}?`, "The organizer sees your reason.");
      if (!answer) return null;

      return this.respond(meeting, "declined", { askScope: false, note: answer.reason });
    },

    /** Confirm a request: it goes on calendars and the call link is made. */
    async confirmRequest(meeting, body) {
      const response = await request(`/meeting/meeting/${meeting.id}/confirm`, { method: "POST", body });
      succesAlert(response.message);
      this.afterChange(response.data);
      this.fetchRequests().catch(() => {});
      this.fetchSummary().catch(() => {});

      return response.data;
    },

    /** Create or update the meeting's Zoom or Google Meet call now, e.g. after a failure. */
    async syncConference(meeting) {
      const response = await request(`/meeting/meeting/${meeting.id}/conference/sync`, { method: "POST" });
      (response.data.conference?.status === "failed" ? errorAlert : succesAlert)(response.message);
      this.afterChange(response.data);

      return response.data;
    },

    async syncCalendar(meeting) {
      const response = await request(`/meeting/meeting/${meeting.id}/calendar/sync`, { method: "POST" });
      (response.data.calendar?.status === "failed" ? errorAlert : succesAlert)(response.message);
      this.afterChange(response.data);

      return response.data;
    },

    async saveAttendance(meeting, entries) {
      const response = await request(`/meeting/meeting/${meeting.id}/attendance`, { method: "POST", body: { entries } });
      this.afterChange(response.data);

      return response.data;
    },

    /**
     * Save the agenda as a new version. Sending the version it was edited
     * from stops a save over someone else's newer agenda; then the latest is
     * loaded so nothing is overwritten.
     */
    async saveAgenda(meeting, items, note = null) {
      try {
        const response = await request(`/meeting/meeting/${meeting.id}/agenda`, {
          method: "PUT",
          body: { items, base_version: meeting.agenda_version ?? 0, note },
        });
        this.afterChange(response.data);

        return response.data;
      } catch (error) {
        if (error.status === 409) await this.fetchMeeting(meeting.id);
        throw error;
      }
    },

    async fetchAgendaVersions(meeting) {
      const response = await $api(`/meeting/meeting/${meeting.id}/agenda/versions`);

      return response.data;
    },

    async restoreAgendaVersion(meeting, version) {
      const response = await request(`/meeting/meeting/${meeting.id}/agenda/versions/${version}/restore`, { method: "POST" });
      succesAlert(response.message);
      this.afterChange(response.data);

      return response.data;
    },

    async addPrepItem(meeting, item) {
      const response = await request(`/meeting/meeting/${meeting.id}/preparation-items`, { method: "POST", body: item });
      this.afterChange(response.data);

      return response.data;
    },

    async updatePrepItem(meeting, item, changes) {
      const response = await request(`/meeting/meeting/${meeting.id}/preparation-items/${item.id}`, { method: "PUT", body: changes });
      this.afterChange(response.data);

      return response.data;
    },

    async removePrepItem(meeting, item) {
      const response = await request(`/meeting/meeting/${meeting.id}/preparation-items/${item.id}`, { method: "DELETE" });
      this.afterChange(response.data);

      return response.data;
    },

    async fetchMinutes(meeting) {
      const response = await $api(`/meeting/meeting/${meeting.id}/minutes`);

      return response.data;
    },

    /** Save the draft's summary and discussion; a stale lock_version reloads the meeting. */
    async saveMinutes(meeting, body) {
      try {
        const response = await request(`/meeting/meeting/${meeting.id}/minutes`, { method: "PUT", body });
        await this.fetchMeeting(meeting.id);
        this.fetchActivities(meeting.id).catch(() => {});

        return response.data;
      } catch (error) {
        if (error.status === 409) await this.fetchMeeting(meeting.id);
        throw error;
      }
    },

    /** submit, approve, return or revise. */
    async minutesAction(meeting, action, body = {}) {
      const response = await request(`/meeting/meeting/${meeting.id}/minutes/${action}`, { method: "POST", body });
      succesAlert(response.message);
      await this.fetchMeeting(meeting.id);
      this.fetchActivities(meeting.id).catch(() => {});

      return response.data;
    },

    async saveOutcome(meeting, kind, item, body) {
      const url = item ? `/meeting/meeting/${meeting.id}/${kind}/${item.id}` : `/meeting/meeting/${meeting.id}/${kind}`;
      const response = await request(url, { method: item ? "PUT" : "POST", body });
      this.afterChange(response.data);

      return response.data;
    },

    async removeOutcome(meeting, kind, item) {
      const response = await request(`/meeting/meeting/${meeting.id}/${kind}/${item.id}`, { method: "DELETE" });
      this.afterChange(response.data);

      return response.data;
    },

    async fetchCarryForward(meeting) {
      const response = await request(`/meeting/meeting/${meeting.id}/carry-forward`);

      return response.data;
    },

    /** Copy the chosen open items of the previous occurrence here. Returns { carried, skipped }. */
    async carryForward(meeting, itemIds) {
      const response = await request(`/meeting/meeting/${meeting.id}/carry-forward`, { method: "POST", body: { item_ids: itemIds } });
      this.afterChange(response.data.meeting);
      if (!response.data.skipped?.length) succesAlert(response.message);

      return response.data;
    },

    async addActionItem(meeting, item) {
      const response = await request(`/meeting/meeting/${meeting.id}/action-items`, { method: "POST", body: item });
      this.afterChange(response.data);

      return response.data;
    },

    async updateActionItem(meeting, item, changes) {
      const response = await request(`/meeting/meeting/${meeting.id}/action-items/${item.id}`, { method: "PUT", body: changes });
      this.afterChange(response.data);

      return response.data;
    },

    /** Push an action item to a later date; the reason is kept in its history. */
    async deferActionItem(meeting, item, body) {
      const response = await $api(`/meeting/meeting/${meeting.id}/action-items/${item.id}/defer`, { method: "POST", body });
      succesAlert(response.message);
      this.afterChange(response.data);

      return response.data;
    },

    async removeActionItem(meeting, item) {
      const response = await request(`/meeting/meeting/${meeting.id}/action-items/${item.id}`, { method: "DELETE" });
      this.afterChange(response.data);

      return response.data;
    },

    /**
     * Turn one action item into a task. Fields in `changes` (title,
     * assignee_id, due_date, priority, project_id) override the item's.
     */
    async convertActionItem(meeting, item, changes = {}) {
      const response = await request(`/meeting/meeting/${meeting.id}/action-items/${item.id}/convert`, { method: "POST", body: changes });
      succesAlert(response.message);
      this.afterChange(response.data);
      this.fetchSummary().catch(() => {});

      return response.data;
    },

    /**
     * Turn every open action item into a task. Returns { converted, failed };
     * the caller shows any items that could not be converted.
     */
    async convertAllActionItems(meeting, changes = {}) {
      const response = await request(`/meeting/meeting/${meeting.id}/action-items/convert-all`, { method: "POST", body: changes });
      this.afterChange(response.data.meeting);
      this.fetchSummary().catch(() => {});
      if (!response.data.failed?.length) succesAlert(response.message);

      return response.data;
    },

    /** Keep the open meeting and the list in step with the server. */
    afterChange(meeting) {
      if (this.meeting?.id === meeting.id) {
        this.meeting = meeting;
        this.fetchActivities(meeting.id).catch(() => {});
      }
      if (this.meetings?.data) {
        const index = this.meetings.data.findIndex((row) => row.id === meeting.id);
        if (index >= 0) this.meetings.data.splice(index, 1, meeting);
      }
    },
  },
});
