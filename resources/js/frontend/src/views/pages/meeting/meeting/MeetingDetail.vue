<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import { toDateString } from "@/store/features/workload/Workload.js";
import ActionItemDeferDialog from "@/views/pages/meeting/meeting/ActionItemDeferDialog.vue";
import ActionItemTaskDialog from "@/views/pages/meeting/meeting/ActionItemTaskDialog.vue";
import MeetingFeedbackCard from "@/views/pages/meeting/meeting/MeetingFeedbackCard.vue";
import MeetingRequestCard from "@/views/pages/meeting/meeting/MeetingRequestCard.vue";
import MeetingAgendaHistory from "@/views/pages/meeting/meeting/MeetingAgendaHistory.vue";
import MeetingCarryForwardDialog from "@/views/pages/meeting/meeting/MeetingCarryForwardDialog.vue";
import MeetingMinutes from "@/views/pages/meeting/meeting/MeetingMinutes.vue";
import MeetingOutcomes from "@/views/pages/meeting/meeting/MeetingOutcomes.vue";
import MeetingPreparation from "@/views/pages/meeting/meeting/MeetingPreparation.vue";
import MeetingFormDrawer from "@/views/pages/meeting/meeting/MeetingFormDrawer.vue";
import {
  ATTENDANCE,
  RSVP,
  browserTimezone,
  describeChanges,
  describeRecurrence,
  durationLabel,
  eventOf,
  isLive,
  isPast,
  localDate,
  longDate,
  meetingType,
  responseSummary,
  timeRange,
} from "@/views/pages/meeting/meeting/meetingDisplay.js";
import EmployeePicker from "@/views/pages/task/task/EmployeePicker.vue";
import { avatarColor, formatDate, formatDateTime, initials, timeAgo } from "@/views/pages/task/task/taskDisplay.js";

const props = defineProps({
  meetingId: { type: [String, Number], required: true },
});

const permission = usePermissionStore();
const meetingPermission = computed(() => permission.getPermission.meeting);
const meetingStore = useMeetingStore();
const meeting = computed(() => meetingStore.meeting);
const notFound = ref(false);

const { setPageCrumb } = usePageCrumb();
watch(meeting, (value) => setPageCrumb(value?.title, value?.code), { immediate: true });

const isCancelled = computed(() => meeting.value?.status === "cancelled");
const past = computed(() => meeting.value && isPast(meeting.value));
const started = computed(() => meeting.value && new Date(meeting.value.starts_at) <= new Date());
const canManage = computed(() => !!(meeting.value?.abilities?.manage && meetingPermission.value?.edit && !isCancelled.value));
const canRespond = computed(() => meeting.value?.abilities?.respond && !past.value && !isCancelled.value);
const isRequest = computed(() => meeting.value?.status === "requested");
const type = computed(() => meetingType(meeting.value?.type?.value));
const people = computed(() => (meeting.value?.participants ?? []).map((row) => row.employee));
const otherZone = computed(() => meeting.value && meeting.value.timezone !== browserTimezone);

const load = async () => {
  notFound.value = false;
  try {
    await meetingStore.fetchMeeting(props.meetingId);
    await meetingStore.fetchActivities(props.meetingId);
  } catch {
    notFound.value = true;
  }
};
onMounted(load);
watch(() => props.meetingId, load);

const respond = (response) => meetingStore.respond(meeting.value, response).catch(() => {});

// Zoom or Google Meet call created for this meeting, if any.
const conference = computed(() => meeting.value?.conference ?? null);
const isSyncing = ref(false);
const syncConference = async () => {
  isSyncing.value = true;
  try {
    await meetingStore.syncConference(meeting.value);
  } catch {
    // The alert is shown by the store.
  } finally {
    isSyncing.value = false;
  }
};
// The meeting's own Google Calendar event; Google Meet calls are one already.
const calendar = computed(() => meeting.value?.calendar ?? null);
const isSyncingCalendar = ref(false);
const syncCalendar = async () => {
  isSyncingCalendar.value = true;
  try {
    await meetingStore.syncCalendar(meeting.value);
  } catch {
    // The alert is shown by the store.
  } finally {
    isSyncingCalendar.value = false;
  }
};
const copyLink = async () => {
  await navigator.clipboard?.writeText(window.location.href);
  succesAlert("Link copied.");
};

// Agenda ------------------------------------------------------------------
const agendaDraft = ref(null);
const editAgenda = () => {
  agendaDraft.value = (meeting.value.agenda ?? []).map((item) => ({ ...item }));
  if (!agendaDraft.value.length) addAgendaItem();
};
const addAgendaItem = () => agendaDraft.value.push({ id: null, title: "", owner_id: null, duration_minutes: 10, description: null });
const moveAgendaItem = (index, offset) => {
  const items = agendaDraft.value;
  const [item] = items.splice(index, 1);
  items.splice(index + offset, 0, item);
};
const draftMinutes = computed(() => (agendaDraft.value ?? []).reduce((sum, item) => sum + (Number(item.duration_minutes) || 0), 0));
const isSavingAgenda = ref(false);
const saveAgenda = async () => {
  isSavingAgenda.value = true;
  try {
    await meetingStore.saveAgenda(
      meeting.value,
      agendaDraft.value
        .filter((item) => item.title?.trim())
        .map((item) => ({ id: item.id || undefined, title: item.title.trim(), owner_id: item.owner_id || null, duration_minutes: Number(item.duration_minutes) || null, description: item.description || null })),
    );
    agendaDraft.value = null;
  } catch {
    // The error was shown.
  } finally {
    isSavingAgenda.value = false;
  }
};

const isHistoryOpen = ref(false);
const isCarryOpen = ref(false);

// While the minutes are in review or approved, the record they cover cannot change.
const minutesLocked = computed(() => meeting.value?.minutes_status && meeting.value.minutes_status !== "draft");
const canEditRecord = computed(() => canManage.value && !minutesLocked.value);

// Action items ------------------------------------------------------------
const newAction = reactive({ title: "", assignee_id: null, due_date: null, busy: false });
const addAction = async () => {
  if (!newAction.title.trim() || newAction.busy) return;
  newAction.busy = true;
  try {
    await meetingStore.addActionItem(meeting.value, { title: newAction.title.trim(), assignee_id: newAction.assignee_id, due_date: newAction.due_date || null });
    Object.assign(newAction, { title: "", assignee_id: null, due_date: null });
  } catch {
    // The error was shown.
  } finally {
    newAction.busy = false;
  }
};
const openActions = computed(() => (meeting.value?.action_items ?? []).filter((item) => !item.task).length);
const canConvert = computed(() => canManage.value && !!meeting.value?.abilities?.convert);

// "Make task" opens the dialog for one item; converting all passes no item.
const taskDialog = reactive({ open: false, item: null });
const deferDialog = reactive({ open: false, item: null });
const openDeferDialog = (item) => Object.assign(deferDialog, { open: true, item });
const ESCALATION_TEXT = { 1: "Owner reminded", 2: "Escalated to managers" };
const isItemOverdue = (item) => item.effective_due_date && item.effective_due_date < toDateString(new Date()) && !["done", "cancelled"].includes(item.task?.status?.category);
const openTaskDialog = (item = null) => Object.assign(taskDialog, { open: true, item });

// Why the add row is missing, so the card never looks broken.
const actionsLockedReason = computed(() => {
  if (!meeting.value || canManage.value) return null;
  if (isCancelled.value) return "This meeting is cancelled, so its action items can no longer change.";
  const managers = [meeting.value.organizer?.name, meeting.value.chair?.name].filter(Boolean);
  const names = [...new Set(managers)].join(" or ");

  return `Only ${names ? `the organizer or host (${names})` : "the organizer or host"} or a meeting admin can add action items and turn them into tasks.`;
});

// Attendance --------------------------------------------------------------
const attendanceDraft = ref({});
watch(
  () => meeting.value?.participants,
  (rows) => (attendanceDraft.value = Object.fromEntries((rows ?? []).map((row) => [row.employee.id, row.attendance]))),
  { immediate: true },
);
const attendanceDirty = computed(() => (meeting.value?.participants ?? []).some((row) => (attendanceDraft.value[row.employee.id] ?? null) !== (row.attendance ?? null)));
const markAll = () => (meeting.value?.participants ?? []).forEach((row) => {
  if (row.rsvp !== "declined") attendanceDraft.value[row.employee.id] ??= "attended";
});
const saveAttendance = () =>
  meetingStore
    .saveAttendance(meeting.value, Object.entries(attendanceDraft.value).map(([id, attendance]) => ({ employee_id: Number(id), attendance: attendance || null })))
    .then(() => succesAlert("Attendance saved."))
    .catch(() => {});
const attendedCount = computed(() => (meeting.value?.participants ?? []).filter((row) => row.attendance === "attended").length);
</script>

<template>
  <div>
    <VCard v-if="meetingStore.isMeetingLoading && !meeting">
      <VSkeletonLoader type="heading, subtitle, paragraph, table-row@3" />
    </VCard>

    <VCard v-else-if="notFound" class="text-center pa-10">
      <VAvatar color="warning" variant="tonal" size="64" class="mb-4">
        <VIcon icon="tabler-lock-question" size="32" />
      </VAvatar>
      <h5 class="text-h5 mb-1">Meeting unavailable</h5>
      <p class="text-medium-emphasis mb-4">This meeting does not exist, or you are not allowed to see it.</p>
      <VBtn :to="{ name: 'meeting-meeting' }" prepend-icon="tabler-arrow-left">Back to meetings</VBtn>
    </VCard>

    <template v-else-if="meeting">
      <VCard class="mb-3">
        <VCardText class="d-flex flex-wrap align-start gap-4">
          <div class="date-badge" :class="`date-badge--${type.color}`">
            <span class="date-badge__month">{{ new Date(meeting.starts_at).toLocaleDateString(undefined, { month: "short" }) }}</span>
            <span class="date-badge__day">{{ new Date(meeting.starts_at).getDate() }}</span>
          </div>

          <div class="flex-grow-1 min-w-0" style="flex-basis: 20rem">
            <div class="d-flex flex-wrap align-center gap-2 mb-1">
              <h1 class="meeting-title text-high-emphasis" :class="{ 'text-decoration-line-through': isCancelled }">{{ meeting.title }}</h1>
              <VChip size="small" :color="type.color" variant="tonal">{{ type.title }}</VChip>
              <VChip v-if="isLive(meeting) && !isCancelled" size="small" color="error" variant="flat">Happening now</VChip>
              <VChip v-if="meeting.visibility?.value === 'confidential'" size="small" variant="outlined" prepend-icon="tabler-lock">Confidential</VChip>
            </div>
            <div class="text-body-1">
              {{ longDate(localDate(meeting.starts_at)) }} · {{ timeRange(meeting) }}
              <span class="text-medium-emphasis">({{ durationLabel(meeting.duration_minutes) }})</span>
            </div>
            <div v-if="otherZone" class="text-body-2 text-medium-emphasis">
              {{ timeRange(meeting, meeting.timezone) }} in {{ meeting.timezone }}
            </div>
            <div class="d-flex flex-wrap align-center gap-x-4 gap-y-1 text-body-2 text-medium-emphasis mt-2">
              <span class="font-mono">{{ meeting.code }}</span>
              <span v-if="meeting.series"><VIcon icon="tabler-repeat" size="14" /> {{ describeRecurrence(meeting.series) }}<template v-if="meeting.is_exception"> · changed for this date</template></span>
              <span v-if="meeting.location"><VIcon icon="tabler-map-pin" size="14" /> {{ meeting.location }}</span>
              <span v-if="conference?.status === 'ready' && !isCancelled">
                <VIcon :icon="conference.provider === 'zoom' ? 'tabler-brand-zoom' : 'tabler-brand-google'" size="14" />
                {{ conference.label }}<template v-if="conference.passcode"> · passcode <span class="font-mono">{{ conference.passcode }}</span></template>
              </span>
              <component
                :is="calendar.url ? 'a' : 'span'"
                v-if="calendar?.status === 'synced' && !isCancelled"
                :href="calendar.url"
                target="_blank"
                rel="noopener"
                :class="{ 'text-medium-emphasis': !calendar.url }"
              >
                <VIcon icon="tabler-calendar-check" size="14" /> In Google Calendar
              </component>
              <RouterLink v-if="meeting.project" :to="{ name: 'project-project-id', params: { id: meeting.project.id }, query: { tab: 'meetings' } }">
                <VIcon icon="tabler-folder" size="14" /> {{ meeting.project.code }} · {{ meeting.project.name }}
              </RouterLink>
              <span>Organized by {{ meeting.organizer?.name }}<template v-if="meeting.chair"> · chaired by {{ meeting.chair.name }}</template></span>
            </div>
          </div>

          <div class="d-flex flex-wrap align-center gap-2">
            <VBtn v-if="meeting.online_url && !isCancelled && !past" :href="meeting.online_url" target="_blank" rel="noopener" prepend-icon="tabler-video" color="success" density="compact">
              Join
            </VBtn>
            <VBtn
              v-if="conference?.host_url && !isCancelled && !past"
              :href="conference.host_url"
              target="_blank"
              rel="noopener"
              variant="outlined"
              color="success"
              density="compact"
              :prepend-icon="conference.provider === 'zoom' ? 'tabler-player-play' : 'tabler-calendar-event'"
            >
              {{ conference.provider === "zoom" ? "Start as host" : "Open in Calendar" }}
            </VBtn>
            <div v-if="canRespond && !isRequest" class="rsvp" role="group" aria-label="Your reply">
              <button
                v-for="value in ['accepted', 'tentative', 'declined']"
                :key="value"
                type="button"
                class="rsvp__btn"
                :class="{ [`is-${RSVP[value].color}`]: meeting.my_rsvp === value }"
                @click="respond(value)"
              >
                <VIcon :icon="RSVP[value].icon" size="15" />
                {{ { accepted: "Going", tentative: "Maybe", declined: "Can't go" }[value] }}
              </button>
            </div>
            <VBtn v-if="canManage" variant="outlined" color="secondary" density="compact" prepend-icon="tabler-pencil" @click="meetingStore.openForm(meeting)">Edit</VBtn>
            <VMenu location="bottom end">
              <template #activator="{ props: menuProps }">
                <IconBtn v-bind="menuProps" aria-label="More actions"><VIcon icon="tabler-dots-vertical" /></IconBtn>
              </template>
              <VList density="compact" min-width="180">
                <VListItem prepend-icon="tabler-link" title="Copy link" @click="copyLink" />
                <VListItem
                  v-if="canManage && meetingPermission?.delete"
                  prepend-icon="tabler-calendar-x"
                  title="Cancel meeting…"
                  base-color="error"
                  @click="meetingStore.cancel(meeting)"
                />
              </VList>
            </VMenu>
          </div>
        </VCardText>
      </VCard>

      <VAlert v-if="isCancelled" type="error" variant="tonal" density="compact" icon="tabler-calendar-x" class="mb-3">
        Cancelled {{ timeAgo(meeting.cancelled_at) }}<template v-if="meeting.cancel_reason">: {{ meeting.cancel_reason }}</template>
      </VAlert>
      <VAlert
        v-else-if="conference && conference.status !== 'ready' && !past"
        :type="conference.status === 'failed' ? 'warning' : 'info'"
        variant="tonal"
        density="compact"
        :icon="conference.status === 'failed' ? 'tabler-video-off' : 'tabler-loader-2'"
        class="mb-3"
      >
        <div class="d-flex flex-wrap align-center gap-2">
          <span class="flex-grow-1">
            <template v-if="conference.status === 'failed'">
              The {{ conference.label }} call could not be set up. The meeting itself is saved.
              <span v-if="canManage && conference.error" class="d-block text-caption">{{ conference.error }}</span>
            </template>
            <template v-else>Setting up the {{ conference.label }} call…</template>
          </span>
          <VBtn v-if="canManage" size="small" variant="tonal" :loading="isSyncing" prepend-icon="tabler-refresh" @click="syncConference">
            {{ conference.status === "failed" ? "Retry" : "Refresh" }}
          </VBtn>
        </div>
      </VAlert>
      <VAlert
        v-if="calendar && calendar.status !== 'synced' && canManage && !past"
        :type="calendar.status === 'failed' ? 'warning' : 'info'"
        variant="tonal"
        density="compact"
        :icon="calendar.status === 'failed' ? 'tabler-calendar-x' : 'tabler-calendar-event'"
        class="mb-3"
      >
        <div class="d-flex flex-wrap align-center gap-2">
          <span class="flex-grow-1">
            <template v-if="calendar.status === 'failed'">
              The meeting could not be added to Google Calendar. The meeting itself is saved.
              <span v-if="calendar.error" class="d-block text-caption">{{ calendar.error }}</span>
            </template>
            <template v-else>Adding the meeting to Google Calendar…</template>
          </span>
          <VBtn size="small" variant="tonal" :loading="isSyncingCalendar" prepend-icon="tabler-refresh" @click="syncCalendar">
            {{ calendar.status === "failed" ? "Retry" : "Refresh" }}
          </VBtn>
        </div>
      </VAlert>
      <VAlert v-if="!isCancelled && !isRequest && canRespond && meeting.my_rsvp === 'invited'" type="info" variant="tonal" density="compact" icon="tabler-mail-question" class="mb-3">
        {{ meeting.organizer?.name }} invited you. Let them know if you can make it.
      </VAlert>

      <div class="detail-columns">
        <div class="d-flex flex-column gap-3 min-w-0">
          <MeetingRequestCard v-if="isRequest" :meeting="meeting" />

          <VCard v-if="meeting.purpose || meeting.objectives || meeting.pre_reading">
            <VCardText class="prep">
              <template v-if="meeting.purpose">
                <div class="label">Purpose</div>
                <p class="text-body-1 mb-0 pre-line">{{ meeting.purpose }}</p>
              </template>
              <template v-if="meeting.objectives">
                <div class="label">Objectives</div>
                <ul class="ps-5 mb-0">
                  <li v-for="line in meeting.objectives.split('\n').filter(Boolean)" :key="line" class="text-body-1">{{ line }}</li>
                </ul>
              </template>
              <template v-if="meeting.pre_reading">
                <div class="label">Pre-reading</div>
                <p class="text-body-2 mb-0 pre-line">{{ meeting.pre_reading }}</p>
              </template>
            </VCardText>
          </VCard>

          <!-- Agenda -->
          <VCard>
            <VCardItem class="py-3">
              <VCardTitle class="text-h6">Agenda</VCardTitle>
              <VCardSubtitle>
                {{ meeting.agenda?.length ?? 0 }} item{{ meeting.agenda?.length === 1 ? "" : "s" }}
                <template v-if="meeting.agenda_minutes"> · {{ meeting.agenda_minutes }} of {{ meeting.duration_minutes }} minutes planned</template>
              </VCardSubtitle>
              <template #append>
                <VBtn v-if="meeting.agenda_version && !agendaDraft" variant="text" size="small" color="secondary" prepend-icon="tabler-history" @click="isHistoryOpen = true">
                  v{{ meeting.agenda_version }}
                </VBtn>
                <VBtn v-if="canEditRecord && !agendaDraft" variant="text" size="small" @click="editAgenda">{{ meeting.agenda?.length ? "Edit" : "Add agenda" }}</VBtn>
              </template>
            </VCardItem>
            <VDivider />

            <VAlert v-if="!agendaDraft && meeting.agenda_overrun_minutes" type="warning" variant="tonal" density="compact" class="ma-3" icon="tabler-clock-exclamation">
              The agenda runs {{ meeting.agenda_overrun_minutes }} minutes over the meeting.
            </VAlert>

            <template v-if="!agendaDraft">
              <div v-for="(item, index) in meeting.agenda" :key="item.id" class="agenda-row">
                <span class="agenda-row__index">{{ index + 1 }}</span>
                <div class="flex-grow-1 min-w-0">
                  <div class="text-body-1 text-high-emphasis">{{ item.title }}</div>
                  <div v-if="item.description" class="text-body-2 text-medium-emphasis pre-line">{{ item.description }}</div>
                </div>
                <span v-if="item.owner" class="d-flex align-center gap-1 text-body-2 text-medium-emphasis">
                  <VAvatar :color="avatarColor(item.owner.id)" variant="tonal" size="22"><span class="avatar-initials">{{ initials(item.owner.name) }}</span></VAvatar>
                  {{ item.owner.name }}
                </span>
                <span class="agenda-row__minutes">{{ item.duration_minutes ? `${item.duration_minutes}m` : "" }}</span>
              </div>
              <VCardText v-if="!meeting.agenda?.length" class="text-body-2 text-medium-emphasis">No agenda yet.</VCardText>
            </template>

            <div v-else class="pa-3 d-flex flex-column gap-2">
              <div v-for="(item, index) in agendaDraft" :key="index" class="agenda-edit">
                <div class="d-flex flex-column">
                  <IconBtn size="x-small" :disabled="index === 0" aria-label="Move up" @click="moveAgendaItem(index, -1)"><VIcon icon="tabler-chevron-up" size="16" /></IconBtn>
                  <IconBtn size="x-small" :disabled="index === agendaDraft.length - 1" aria-label="Move down" @click="moveAgendaItem(index, 1)"><VIcon icon="tabler-chevron-down" size="16" /></IconBtn>
                </div>
                <AppTextField v-model="item.title" density="compact" placeholder="Topic" class="flex-grow-1" />
                <EmployeePicker v-model="item.owner_id" density="compact" placeholder="Owner" :known="people" style="inline-size: 12rem" />
                <AppTextField v-model.number="item.duration_minutes" type="number" min="1" density="compact" suffix="min" style="max-inline-size: 6.5rem" />
                <IconBtn size="small" aria-label="Remove" @click="agendaDraft.splice(index, 1)"><VIcon icon="tabler-trash" size="18" /></IconBtn>
              </div>
              <div class="d-flex flex-wrap align-center gap-2 mt-1">
                <VBtn variant="text" size="small" prepend-icon="tabler-plus" @click="addAgendaItem">Add item</VBtn>
                <span class="text-caption" :class="draftMinutes > meeting.duration_minutes ? 'text-warning' : 'text-medium-emphasis'">
                  {{ draftMinutes }} of {{ meeting.duration_minutes }} minutes
                </span>
                <VSpacer />
                <VBtn variant="outlined" color="secondary" size="small" @click="agendaDraft = null">Cancel</VBtn>
                <VBtn size="small" :loading="isSavingAgenda" @click="saveAgenda">Save agenda</VBtn>
              </div>
            </div>
          </VCard>

          <MeetingMinutes :meeting="meeting" />
          <MeetingOutcomes :meeting="meeting" :can-manage="canManage" />

          <!-- Action items: follow-up work that becomes tasks -->
          <VCard>
            <VCardItem class="py-3">
              <VCardTitle class="text-h6">Action items</VCardTitle>
              <VCardSubtitle>
                <template v-if="meeting.action_items?.length">
                  {{ meeting.action_items.length - openActions }} of {{ meeting.action_items.length }} turned into tasks
                </template>
                <template v-else>Work agreed in this meeting</template>
              </VCardSubtitle>
              <template v-if="canConvert && openActions" #append>
                <VBtn size="small" prepend-icon="tabler-checkbox" @click="openTaskDialog()">
                  Make {{ openActions === 1 ? "task" : `all ${openActions} tasks` }}
                </VBtn>
              </template>
            </VCardItem>
            <VDivider />

            <div v-if="canEditRecord && meeting.carry_forward_count" class="carry-banner">
              <VIcon icon="tabler-arrow-forward-up" size="18" color="warning" />
              <span class="flex-grow-1 text-body-2">
                {{ meeting.carry_forward_count }} action item{{ meeting.carry_forward_count === 1 ? " is" : "s are" }} still open from the previous meeting.
              </span>
              <VBtn size="small" variant="tonal" color="warning" @click="isCarryOpen = true">Review</VBtn>
            </div>

            <!-- How it works, until the first item is added -->
            <div v-if="canEditRecord && !meeting.action_items?.length" class="action-steps">
              <div class="action-step">
                <span class="action-step__no">1</span>
                <span><b>Write</b> what needs to be done below, with an owner and a due date.</span>
              </div>
              <div class="action-step">
                <span class="action-step__no">2</span>
                <span><b>Make task</b> turns it into a real task, in a project if you like.</span>
              </div>
              <div class="action-step">
                <span class="action-step__no">3</span>
                <span>It shows in <b>Tasks</b> and the owner's <b>My Work</b>, and its status is tracked here.</span>
              </div>
            </div>

            <div v-for="item in meeting.action_items" :key="item.id" class="action-row">
              <VIcon :icon="item.task ? 'tabler-circle-check' : 'tabler-circle-dashed'" :color="item.task ? 'success' : undefined" size="18" class="flex-shrink-0" />
              <div class="flex-grow-1 min-w-0">
                <div class="text-body-1 text-high-emphasis">{{ item.title }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ item.assignee?.name ?? "No owner" }}<template v-if="item.effective_due_date">
                    · <span :class="isItemOverdue(item) && 'text-error'">due {{ formatDate(item.effective_due_date) }}</span>
                  </template>
                  <template v-if="item.due_date && item.effective_due_date !== item.due_date"> (agreed {{ formatDate(item.due_date) }})</template>
                  <RouterLink v-if="item.carried_from" :to="{ name: 'meeting-meeting-id', params: { id: item.carried_from.meeting_id } }" class="text-warning">
                    · carried from {{ item.carried_from.meeting_code }}
                  </RouterLink>
                  <template v-for="copy in item.carried_to ?? []" :key="copy.meeting_id">
                    <RouterLink :to="{ name: 'meeting-meeting-id', params: { id: copy.meeting_id } }"> · carried to {{ copy.meeting_code }}</RouterLink>
                  </template>
                </div>
                <div v-if="item.deferral_count || item.escalation" class="d-flex flex-wrap gap-1 mt-1">
                  <VChip v-if="item.deferral_count" size="x-small" color="warning" variant="tonal" prepend-icon="tabler-calendar-time">
                    Deferred {{ item.deferral_count }}×
                    <VTooltip activator="parent" max-width="340">
                      <div v-for="(deferral, index) in item.deferrals" :key="index" class="py-1">
                        {{ deferral.from_date ? formatDate(deferral.from_date) : "No date" }} → {{ formatDate(deferral.to_date) }}: “{{ deferral.reason }}”
                        <span class="text-disabled">— {{ deferral.by ?? "someone" }}, {{ timeAgo(deferral.at) }}</span>
                      </div>
                    </VTooltip>
                  </VChip>
                  <VChip v-if="item.escalation" size="x-small" color="error" variant="tonal" prepend-icon="tabler-alarm">
                    {{ ESCALATION_TEXT[item.escalation.level] ?? "Escalated" }}
                    <VTooltip activator="parent">{{ item.escalation.days_overdue }} days overdue · {{ formatDateTime(item.escalation.at) }}</VTooltip>
                  </VChip>
                </div>
              </div>
              <IconBtn v-if="item.can_defer && (item.effective_due_date || !item.task)" size="small" :aria-label="`Defer ${item.title}`" @click="openDeferDialog(item)">
                <VIcon icon="tabler-calendar-time" size="18" />
                <VTooltip activator="parent">Defer with a reason</VTooltip>
              </IconBtn>
              <template v-if="item.task">
                <VChip
                  v-if="item.task.can_view"
                  size="small"
                  :to="{ name: 'task-task-id', params: { id: item.task.id } }"
                  :color="item.task.status?.color"
                  variant="tonal"
                  prepend-icon="tabler-arrow-up-right"
                >
                  <span class="font-mono">{{ item.task.code }}</span>&nbsp;· {{ item.task.status?.name }}
                </VChip>
                <VChip v-else size="small" variant="outlined"><span class="font-mono">{{ item.task.code }}</span></VChip>
              </template>
              <template v-else-if="canManage">
                <VBtn v-if="canConvert" size="small" variant="tonal" prepend-icon="tabler-arrow-right-circle" @click="openTaskDialog(item)">
                  Make task
                </VBtn>
                <IconBtn v-if="canEditRecord" size="small" aria-label="Remove action item" @click="meetingStore.removeActionItem(meeting, item)"><VIcon icon="tabler-trash" size="18" /></IconBtn>
              </template>
              <VChip v-else size="small" variant="outlined" class="text-medium-emphasis">Not a task yet</VChip>
            </div>

            <div v-if="canManage && minutesLocked" class="action-note">
              <VIcon icon="tabler-lock" size="14" />
              The minutes are {{ meeting.minutes_status === "approved" ? "approved" : "in review" }}, so action items cannot be added or removed. They can still become tasks.
            </div>
            <div v-if="canEditRecord" class="action-add">
              <AppTextField
                v-model="newAction.title"
                density="compact"
                placeholder="New action item, e.g. Send the demo recording to the client"
                class="action-add__title"
                prepend-inner-icon="tabler-plus"
                @keydown.enter.prevent="addAction"
              />
              <EmployeePicker v-model="newAction.assignee_id" density="compact" placeholder="Owner (optional)" :known="people" class="action-add__owner" />
              <div class="action-add__due">
                <AppDateTimePicker v-model="newAction.due_date" density="compact" placeholder="Due date" clearable :config="{ dateFormat: 'Y-m-d' }" />
              </div>
              <VBtn :loading="newAction.busy" :disabled="!newAction.title.trim()" @click="addAction">Add</VBtn>
            </div>
            <div v-if="canManage && !canConvert && openActions" class="action-note">
              <VIcon icon="tabler-lock" size="14" />
              You can add action items, but turning them into tasks needs permission to create tasks.
            </div>

            <div v-if="actionsLockedReason" class="action-note">
              <VIcon icon="tabler-info-circle" size="14" />
              <span>
                <template v-if="!meeting.action_items?.length">No action items yet. </template>{{ actionsLockedReason }}
              </span>
            </div>
          </VCard>

          <ActionItemTaskDialog v-model="taskDialog.open" :meeting="meeting" :item="taskDialog.item" />
          <ActionItemDeferDialog v-model="deferDialog.open" :meeting="meeting" :item="deferDialog.item" />
          <MeetingAgendaHistory v-model="isHistoryOpen" :meeting="meeting" :can-manage="canManage" />
          <MeetingCarryForwardDialog v-model="isCarryOpen" :meeting="meeting" />
        </div>

        <div class="d-flex flex-column gap-3 min-w-0">
          <!-- Preparation matters before the meeting; afterwards only its record is shown. -->
          <MeetingPreparation v-if="!isCancelled && (!past || meeting.preparation?.length)" :meeting="meeting" :can-manage="canManage && !past" />

          <!-- After the meeting: participants rate it -->
          <MeetingFeedbackCard v-if="past && !isCancelled" :meeting="meeting" />

          <!-- People -->
          <VCard>
            <VCardItem class="py-3">
              <VCardTitle class="text-h6">People</VCardTitle>
              <VCardSubtitle>{{ started ? `${attendedCount} attended · ` : "" }}{{ responseSummary(meeting) }}</VCardSubtitle>
              <template #append>
                <VBtn v-if="canManage && started && !Object.values(attendanceDraft).some(Boolean)" variant="text" size="small" @click="markAll">Mark all present</VBtn>
              </template>
            </VCardItem>
            <VDivider />
            <div v-for="row in meeting.participants" :key="row.employee.id" class="person-row">
              <VAvatar :color="avatarColor(row.employee.id)" variant="tonal" size="30"><span class="avatar-initials">{{ initials(row.employee.name) }}</span></VAvatar>
              <div class="flex-grow-1 min-w-0">
                <div class="text-body-2 font-weight-medium text-high-emphasis text-truncate">{{ row.employee.name }}</div>
                <div class="text-caption text-medium-emphasis">
                  <template v-if="row.employee.id === meeting.organizer_id">Organizer</template>
                  <template v-else-if="row.employee.id === meeting.chair_id">Chair</template>
                  <template v-else>{{ row.is_required ? "Required" : "Optional" }}</template>
                </div>
              </div>
              <AppSelect
                v-if="canManage && started"
                v-model="attendanceDraft[row.employee.id]"
                :items="ATTENDANCE"
                density="compact"
                placeholder="Attendance"
                clearable
                style="max-inline-size: 9.5rem"
              />
              <span v-else-if="row.attendance" class="text-caption" :class="`text-${ATTENDANCE.find((item) => item.value === row.attendance)?.color}`">
                {{ ATTENDANCE.find((item) => item.value === row.attendance)?.title }}
              </span>
              <span v-else class="d-flex align-center gap-1 text-caption" :class="`text-${RSVP[row.rsvp].color}`">
                <VIcon :icon="RSVP[row.rsvp].icon" size="15" />{{ RSVP[row.rsvp].title }}
                <VTooltip v-if="row.rsvp_note" activator="parent">{{ row.rsvp_note }}</VTooltip>
              </span>
            </div>
            <div v-if="canManage && started && attendanceDirty" class="d-flex justify-end pa-3">
              <VBtn size="small" @click="saveAttendance">Save attendance</VBtn>
            </div>
          </VCard>

          <!-- History -->
          <VCard>
            <VCardItem class="py-3">
              <VCardTitle class="text-h6">History</VCardTitle>
            </VCardItem>
            <VDivider />
            <div v-for="activity in meetingStore.activities.data" :key="activity.id" class="history-row">
              <VAvatar :color="eventOf(activity).color" variant="tonal" size="26"><VIcon :icon="eventOf(activity).icon" size="14" /></VAvatar>
              <div class="flex-grow-1 min-w-0">
                <div class="text-body-2">
                  <span class="font-weight-medium text-high-emphasis">{{ activity.user?.name ?? "System" }}</span>
                  {{ eventOf(activity).label }}
                  <span class="text-disabled">
                    · {{ timeAgo(activity.created_at) }}
                    <VTooltip activator="parent">{{ formatDateTime(activity.created_at) }}</VTooltip>
                  </span>
                </div>
                <div v-for="line in describeChanges(activity)" :key="line" class="text-caption text-medium-emphasis">{{ line }}</div>
                <div v-if="activity.reason" class="text-caption reason mt-1"><VIcon icon="tabler-quote" size="12" /> {{ activity.reason }}</div>
              </div>
            </div>
            <VCardText v-if="!meetingStore.activities.data?.length" class="text-body-2 text-medium-emphasis">No history yet.</VCardText>
          </VCard>
        </div>
      </div>

      <MeetingFormDrawer @saved="load" />
    </template>
  </div>
</template>

<style scoped>
.carry-banner {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.08);
  background: rgba(var(--v-theme-warning), 0.06);
  gap: 10px;
  padding-block: 8px;
  padding-inline: 16px;
}

.date-badge {
  display: flex;
  flex: 0 0 auto;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  border-radius: 10px;
  background: rgba(var(--v-theme-on-surface), 0.05);
  block-size: 52px;
  inline-size: 52px;
}

.date-badge--primary { background: rgba(var(--v-theme-primary), 0.1); color: rgb(var(--v-theme-primary)); }
.date-badge--success { background: rgba(var(--v-theme-success), 0.12); color: rgb(var(--v-theme-success)); }
.date-badge--info { background: rgba(var(--v-theme-info), 0.1); color: rgb(var(--v-theme-info)); }
.date-badge--warning { background: rgba(var(--v-theme-warning), 0.14); color: rgb(var(--v-theme-warning)); }
.date-badge--error { background: rgba(var(--v-theme-error), 0.1); color: rgb(var(--v-theme-error)); }

.date-badge__month {
  font-size: 10.5px;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.date-badge__day {
  font-family: var(--font-mono);
  font-size: 20px;
  font-weight: 600;
  line-height: 1;
}

.meeting-title {
  font-size: 1.3rem;
  font-weight: 700;
  letter-spacing: -0.015em;
  line-height: 1.3;
}

.rsvp {
  display: flex;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
}

.rsvp__btn {
  display: flex;
  align-items: center;
  font-size: 13px;
  font-weight: 500;
  gap: 4px;
  padding-block: 4px;
  padding-inline: 12px;
}

.rsvp__btn + .rsvp__btn {
  border-inline-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.rsvp__btn:hover { background: rgba(var(--v-theme-on-surface), 0.04); }
.rsvp__btn.is-success { background: rgba(var(--v-theme-success), 0.14); color: rgb(var(--v-theme-success)); }
.rsvp__btn.is-warning { background: rgba(var(--v-theme-warning), 0.16); color: rgb(var(--v-theme-warning)); }
.rsvp__btn.is-error { background: rgba(var(--v-theme-error), 0.12); color: rgb(var(--v-theme-error)); }

.detail-columns {
  display: grid;
  align-items: start;
  gap: 12px;
  grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr);
}

@media (max-width: 1099px) {
  .detail-columns {
    grid-template-columns: minmax(0, 1fr);
  }
}

.prep {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.label {
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.06em;
  margin-block-start: 6px;
  text-transform: uppercase;
}

.pre-line {
  white-space: pre-line;
}

.agenda-row {
  display: flex;
  align-items: flex-start;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  gap: 12px;
  padding-block: 10px;
  padding-inline: 16px;
}

.agenda-row__index {
  display: inline-flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: rgba(var(--v-theme-on-surface), 0.06);
  block-size: 22px;
  font-family: var(--font-mono);
  font-size: 11px;
  inline-size: 22px;
}

.agenda-row__minutes {
  flex: 0 0 3rem;
  color: rgba(var(--v-theme-on-surface), 0.55);
  font-family: var(--font-mono);
  font-size: 12px;
  text-align: end;
}

.agenda-edit {
  display: flex;
  align-items: center;
  gap: 8px;
}

.action-row,
.person-row,
.history-row {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  gap: 10px;
  padding-block: 10px;
  padding-inline: 16px;
}

.history-row {
  align-items: flex-start;
}

.action-steps {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding-block: 14px;
  padding-inline: 16px;
}

.action-step {
  display: flex;
  align-items: flex-start;
  color: rgba(var(--v-theme-on-surface), 0.75);
  font-size: 13px;
  gap: 10px;
}

.action-step__no {
  display: flex;
  flex: 0 0 auto;
  align-items: center;
  justify-content: center;
  border-radius: 50%;
  background: rgba(var(--v-theme-primary), 0.1);
  block-size: 20px;
  color: rgb(var(--v-theme-primary));
  font-family: var(--font-mono);
  font-size: 11px;
  font-weight: 600;
  inline-size: 20px;
}

.action-note {
  display: flex;
  align-items: flex-start;
  color: rgba(var(--v-theme-on-surface), 0.6);
  font-size: 12.5px;
  gap: 6px;
  padding-block: 12px;
  padding-inline: 16px;
}

.action-add {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  border-block-start: 1px solid var(--wm-line-soft);
  background: rgba(var(--v-theme-on-surface), 0.02);
  gap: 8px;
  padding-block: 12px;
  padding-inline: 16px;
}

.action-add__title {
  flex: 1 1 100%;
}

.action-add__owner {
  flex: 1 1 12rem;
}

.action-add__due {
  flex: 0 1 11rem;
  min-inline-size: 9rem;
}

.avatar-initials {
  font-size: 10px;
  font-weight: 600;
}

.reason {
  display: inline-block;
  border-radius: 6px;
  background: rgba(var(--v-theme-on-surface), 0.04);
  padding-block: 2px;
  padding-inline: 8px;
}
</style>
