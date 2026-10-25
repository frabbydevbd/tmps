<script setup>
import { usePermissionStore } from "@/store/Permission.js";
import { useMeetingStore } from "@/store/features/meeting/Meeting.js";
import MeetingCalendar from "@/views/pages/meeting/meeting/MeetingCalendar.vue";
import MeetingRequestsPanel from "@/views/pages/meeting/meeting/MeetingRequestsPanel.vue";
import MeetingCard from "@/views/pages/meeting/meeting/MeetingCard.vue";
import MeetingFormDrawer from "@/views/pages/meeting/meeting/MeetingFormDrawer.vue";
import {
  MEETING_TYPES,
  addDays,
  dayLabel,
  isPast,
  localDate,
  localTime,
  longDate,
  meetingType,
  shortDate,
  todayKey,
  utcBoundary,
  weekStart,
} from "@/views/pages/meeting/meeting/meetingDisplay.js";
import { useDisplay } from "vuetify";

const props = defineProps({
  // Shows only this project's meetings, without the page header.
  projectId: { type: Number, default: null },
});

const route = useRoute();
const router = useRouter();
const { smAndDown } = useDisplay();
const permission = usePermissionStore();
const meetingPermission = computed(() => permission.getPermission.meeting);

const meetingStore = useMeetingStore();
const search = meetingStore.search;
const meetings = computed(() => meetingStore.getMeetings?.data ?? []);

// Agenda or week calendar, remembered per browser.
const LAYOUT_KEY = "meeting.layout";
const readLayout = () => {
  try {
    return localStorage.getItem(LAYOUT_KEY) === "calendar" ? "calendar" : "agenda";
  } catch {
    return "agenda";
  }
};
const layout = ref(readLayout());
watch(layout, (value) => {
  try {
    localStorage.setItem(LAYOUT_KEY, value);
  } catch {
    // Storage can be blocked; the choice still applies for this visit.
  }
});

const when = ref("upcoming");
const week = ref(weekStart(todayKey()));
const AGENDA_DAYS = 28;

const range = computed(() => {
  if (layout.value === "calendar") return { from: week.value, to: addDays(week.value, 7), direction: "asc" };
  if (when.value === "past") return { from: addDays(todayKey(), -AGENDA_DAYS), to: addDays(todayKey(), 1), direction: "desc" };

  return { from: todayKey(), to: addDays(todayKey(), AGENDA_DAYS), direction: "asc" };
});

const involvementItems = [
  { value: "mine", title: "My meetings" },
  { value: "organizing", title: "I organize" },
  { value: "invited", title: "I'm invited" },
];
const typeItems = MEETING_TYPES.map((type) => ({ value: type.value, title: type.title }));

const load = () => {
  Object.assign(search, {
    from: utcBoundary(range.value.from),
    to: utcBoundary(range.value.to),
    sort_direction: range.value.direction,
    project_id: props.projectId ?? null,
  });
  meetingStore.get().catch(() => {});
};
const loadLater = debounce(load, 350);
watch(range, load);
watch(() => [search.search_data, search.involvement, search.type, search.with_cancelled], loadLater);

// Agenda groups by day in the viewer's timezone; past meetings today stay in "upcoming".
const groups = computed(() => {
  const now = new Date();
  const rows = meetings.value.filter((meeting) =>
    layout.value === "calendar" || when.value === "past" ? true : new Date(meeting.ends_at) > now || localDate(meeting.starts_at) === todayKey(),
  );
  const result = [];
  rows.forEach((meeting) => {
    const key = localDate(meeting.starts_at);
    let group = result.at(-1);
    if (group?.key !== key) {
      group = { key, meetings: [] };
      result.push(group);
    }
    group.meetings.push(meeting);
  });

  return result;
});

// Requests have their own panel above.
const waiting = computed(() => meetings.value.filter((meeting) => meeting.my_rsvp === "invited" && !isPast(meeting) && meeting.status === "scheduled").slice(0, 6));
const byType = computed(() => {
  const counts = {};
  meetings.value.filter((meeting) => meeting.status !== "cancelled").forEach((meeting) => {
    counts[meeting.type?.value] = (counts[meeting.type?.value] ?? 0) + 1;
  });

  return Object.entries(counts).map(([value, count]) => ({ ...meetingType(value), count })).sort((a, b) => b.count - a.count);
});

const subtitle = computed(() => {
  const summary = meetingStore.summary;
  if (!summary) return "Plan meetings, collect replies and turn decisions into tasks.";

  return [
    `${summary.today} today`,
    `${summary.this_week} this week`,
    summary.pending_rsvp ? `${summary.pending_rsvp} waiting for your reply` : null,
    `${summary.open_action_items} open action item${summary.open_action_items === 1 ? "" : "s"}`,
  ]
    .filter(Boolean)
    .join(" · ");
});

const weekTitle = computed(() => `${shortDate(week.value)} – ${shortDate(addDays(week.value, 6))}`);
const hasFilters = computed(() => !!(search.search_data || search.type || search.with_cancelled || (props.projectId ? false : search.involvement !== "mine")));
const clearFilters = () => Object.assign(search, { search_data: "", type: null, with_cancelled: null, involvement: props.projectId ? null : "mine" });

const schedule = (date = null) =>
  meetingStore.openForm(null, { ...(date ? { date } : {}), ...(props.projectId ? { project_id: props.projectId } : {}) });

const afterSave = (meeting) => {
  load();
  if (!props.projectId && meeting?.id) router.push({ name: "meeting-meeting-id", params: { id: meeting.id } });
};

const emptyText = computed(() => {
  if (hasFilters.value) return ["No meetings match these filters", "Try another filter or clear them."];
  if (layout.value === "calendar") return null;
  if (when.value === "past") return ["No meetings in the last four weeks", "Past meetings show here with their notes and action items."];

  return ["Nothing scheduled", "Meetings in the next four weeks show here."];
});

onMounted(() => {
  search.involvement = props.projectId ? null : search.involvement ?? "mine";
  load();
  meetingStore.fetchSummary().catch(() => {});
  // "New → Meeting" lands here with ?new=1.
  if (route.query.new && meetingPermission.value?.create) {
    schedule();
    router.replace({ query: { ...route.query, new: undefined } });
  }
});
onBeforeUnmount(() => {
  if (props.projectId) Object.assign(search, { project_id: null, involvement: "mine" });
});
</script>

<template>
  <div>
    <PageHeader v-if="!props.projectId" title="Meetings" :subtitle="subtitle">
      <div class="segmented" role="group" aria-label="Layout">
        <button type="button" :class="{ 'is-active': layout === 'agenda' }" @click="layout = 'agenda'">Agenda</button>
        <button type="button" :class="{ 'is-active': layout === 'calendar' }" @click="layout = 'calendar'">Calendar</button>
      </div>
      <VBtn v-if="meetingPermission?.create" density="compact" prepend-icon="tabler-calendar-plus" class="page-cta" @click="schedule()">Schedule</VBtn>
    </PageHeader>
    <div v-else class="d-flex flex-wrap align-center gap-2 mb-3">
      <h3 class="text-h6">Meetings</h3>
      <span class="text-body-2 text-medium-emphasis">Meetings linked to this project that you can see</span>
      <VSpacer />
      <div class="segmented" role="group" aria-label="Layout">
        <button type="button" :class="{ 'is-active': layout === 'agenda' }" @click="layout = 'agenda'">Agenda</button>
        <button type="button" :class="{ 'is-active': layout === 'calendar' }" @click="layout = 'calendar'">Calendar</button>
      </div>
      <VBtn v-if="meetingPermission?.create" density="compact" prepend-icon="tabler-calendar-plus" @click="schedule()">Schedule</VBtn>
    </div>

    <VCard class="mb-3">
      <VCardText class="filter-bar">
        <div class="d-flex align-center gap-2 flex-wrap">
          <AppTextField v-model="search.search_data" class="filter-search" density="compact" clearable prepend-inner-icon="tabler-search" placeholder="Search meetings" />
          <FacetMenu v-if="!props.projectId" v-model="search.involvement" label="Show" all-label="All I can see" :items="involvementItems" />
          <FacetMenu v-model="search.type" label="Type" all-label="Any" :items="typeItems" />
          <button type="button" class="facet-btn" :class="{ 'is-active': search.with_cancelled }" @click="search.with_cancelled = search.with_cancelled ? null : 1">
            <VIcon :icon="search.with_cancelled ? 'tabler-square-check' : 'tabler-square'" size="14" />
            <span class="facet-btn__value">Cancelled</span>
          </button>
          <VSpacer />
          <VBtn v-if="hasFilters" variant="text" size="small" color="error" @click="clearFilters">Reset</VBtn>
          <template v-if="layout === 'agenda'">
            <div class="segmented segmented--small" role="group" aria-label="Period">
              <button type="button" :class="{ 'is-active': when === 'upcoming' }" @click="when = 'upcoming'">Upcoming</button>
              <button type="button" :class="{ 'is-active': when === 'past' }" @click="when = 'past'">Past</button>
            </div>
          </template>
          <template v-else>
            <div class="d-flex align-center gap-1">
              <IconBtn size="small" aria-label="Previous week" @click="week = addDays(week, -7)"><VIcon icon="tabler-chevron-left" /></IconBtn>
              <VBtn size="small" variant="outlined" color="secondary" @click="week = weekStart(todayKey())">Today</VBtn>
              <IconBtn size="small" aria-label="Next week" @click="week = addDays(week, 7)"><VIcon icon="tabler-chevron-right" /></IconBtn>
              <span class="text-body-2 font-weight-medium ms-1">{{ weekTitle }}</span>
            </div>
          </template>
        </div>
      </VCardText>
    </VCard>

    <MeetingRequestsPanel v-if="!props.projectId" />

    <VProgressLinear v-if="meetingStore.isLoading" indeterminate height="2" class="mb-2" />

    <MeetingCalendar
      v-if="layout === 'calendar'"
      :meetings="meetings"
      :week-start="week"
      :can-create="!!meetingPermission?.create"
      @create="schedule"
    />

    <div v-else class="agenda-columns" :class="{ 'is-embedded': props.projectId || smAndDown }">
      <div class="d-flex flex-column gap-3 min-w-0">
        <template v-for="group in groups" :key="group.key">
          <div class="day-heading">
            <span class="text-high-emphasis font-weight-semibold">{{ dayLabel(group.key) }}</span>
            <span class="text-medium-emphasis">{{ longDate(group.key) }}</span>
            <span class="text-disabled ms-auto">{{ group.meetings.length }} meeting{{ group.meetings.length === 1 ? "" : "s" }}</span>
          </div>
          <MeetingCard v-for="meeting in group.meetings" :key="meeting.id" :meeting="meeting" />
        </template>

        <VCard v-if="!groups.length && !meetingStore.isLoading && emptyText" class="text-center pa-10">
          <VAvatar color="primary" variant="tonal" size="56" class="mb-3">
            <VIcon :icon="hasFilters ? 'tabler-filter-search' : 'tabler-calendar-event'" size="28" />
          </VAvatar>
          <h6 class="text-h6 mb-1">{{ emptyText[0] }}</h6>
          <p class="text-medium-emphasis mb-4">{{ emptyText[1] }}</p>
          <VBtn v-if="hasFilters" variant="outlined" color="secondary" @click="clearFilters">Reset filters</VBtn>
          <VBtn v-else-if="meetingPermission?.create && when === 'upcoming'" prepend-icon="tabler-calendar-plus" @click="schedule()">Schedule a meeting</VBtn>
        </VCard>
      </div>

      <div v-if="!props.projectId && !smAndDown" class="d-flex flex-column gap-3 min-w-0">
        <VCard>
          <VCardItem class="py-3">
            <VCardTitle class="text-h6">Waiting for your answer</VCardTitle>
          </VCardItem>
          <VDivider />
          <RouterLink v-for="meeting in waiting" :key="meeting.id" :to="{ name: 'meeting-meeting-id', params: { id: meeting.id } }" class="side-row">
            <div class="min-w-0 flex-grow-1">
              <div class="text-body-2 font-weight-medium text-high-emphasis text-truncate">{{ meeting.title }}</div>
              <div class="text-caption text-medium-emphasis">{{ dayLabel(localDate(meeting.starts_at)) }} · {{ localTime(meeting.starts_at) }} · {{ meeting.organizer?.name }}</div>
            </div>
            <VIcon icon="tabler-chevron-right" size="16" class="text-disabled" />
          </RouterLink>
          <VCardText v-if="!waiting.length" class="text-body-2 text-medium-emphasis">You have replied to everything coming up.</VCardText>
        </VCard>

        <VCard>
          <VCardItem class="py-3">
            <VCardTitle class="text-h6">{{ when === "past" ? "Last four weeks" : "Next four weeks" }}</VCardTitle>
          </VCardItem>
          <VDivider />
          <VCardText>
            <div v-for="type in byType" :key="type.value" class="d-flex align-center gap-2 mb-2">
              <VIcon icon="tabler-circle-filled" :color="type.color" size="10" />
              <span class="text-body-2 flex-grow-1">{{ type.title }}</span>
              <span class="font-mono text-body-2 font-weight-medium">{{ type.count }}</span>
            </div>
            <div v-if="!byType.length" class="text-body-2 text-medium-emphasis">No meetings.</div>
          </VCardText>
        </VCard>
      </div>
    </div>

    <MeetingFormDrawer @saved="afterSave" />
  </div>
</template>

<style scoped>
.agenda-columns {
  display: grid;
  align-items: start;
  gap: 12px;
  grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr);
}

.agenda-columns.is-embedded {
  grid-template-columns: minmax(0, 1fr);
}

.day-heading {
  display: flex;
  align-items: baseline;
  font-size: 13px;
  gap: 8px;
  padding-block: 6px 0;
  padding-inline: 2px;
}

.side-row {
  display: flex;
  align-items: center;
  border-block-end: 1px solid rgba(var(--v-border-color), 0.07);
  color: inherit;
  gap: 10px;
  padding-block: 10px;
  padding-inline: 16px;
  text-decoration: none;
}

.side-row:hover {
  background: rgba(var(--v-theme-on-surface), 0.02);
}

.filter-search {
  flex: 1 1 14rem;
  max-inline-size: 22rem;
  min-inline-size: 0;
}

.segmented--small button {
  font-size: 12px;
}
</style>
