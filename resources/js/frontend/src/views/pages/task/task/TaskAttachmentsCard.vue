<script setup>
import { useTaskStore } from "@/store/features/task/Task.js";
import { formatDateTime, timeAgo } from "@/views/pages/task/task/taskDisplay.js";
import Swal from "sweetalert2";

/**
 * Files on a task. Uploads and downloads go through the API with the user's
 * token, so a file is never reachable by a public link.
 */
const props = defineProps({
  task: { type: Object, required: true },
  // Drawer use: no card chrome.
  compact: { type: Boolean, default: false },
});

const taskStore = useTaskStore();
const files = ref([]);
const uploads = ref([]);
const isLoading = ref(false);
const isDragging = ref(false);
const fileInput = ref(null);
const canUpload = computed(() => !props.task.archived_at);

const ACCEPT = ".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.odt,.ods,.odp,.rtf,.txt,.csv,.md,.png,.jpg,.jpeg,.gif,.webp,.zip";

const ICONS = {
  pdf: ["tabler-file-type-pdf", "error"],
  doc: ["tabler-file-type-doc", "info"],
  docx: ["tabler-file-type-docx", "info"],
  odt: ["tabler-file-text", "info"],
  rtf: ["tabler-file-text", "info"],
  xls: ["tabler-file-type-xls", "success"],
  xlsx: ["tabler-file-spreadsheet", "success"],
  ods: ["tabler-file-spreadsheet", "success"],
  csv: ["tabler-file-type-csv", "success"],
  ppt: ["tabler-file-type-ppt", "warning"],
  pptx: ["tabler-presentation", "warning"],
  odp: ["tabler-presentation", "warning"],
  zip: ["tabler-file-zip", "secondary"],
  txt: ["tabler-file-text", "secondary"],
  md: ["tabler-markdown", "secondary"],
};
const iconOf = (file) =>
  ["png", "jpg", "jpeg", "gif", "webp"].includes(file.extension) ? ["tabler-photo", "primary"] : ICONS[file.extension] ?? ["tabler-file", "secondary"];

const formatSize = (bytes) => {
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(bytes < 10240 ? 1 : 0)} KB`;

  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
};

const firstError = (error, fallback) =>
  Object.values(error.data?.errors ?? {})[0]?.[0] ?? error.data?.message ?? fallback;

const load = async () => {
  isLoading.value = true;
  try {
    const response = await $api(`/task/task/${props.task.id}/attachments`);
    files.value = response.data;
  } finally {
    isLoading.value = false;
  }
};

const setCount = (delta) => {
  if (taskStore.task?.id === props.task.id) {
    taskStore.task.attachments_count = Math.max((taskStore.task.attachments_count ?? 0) + delta, 0);
    taskStore.fetchActivities(props.task.id);
  }
};

const upload = async (list) => {
  for (const file of Array.from(list ?? [])) {
    const entry = reactive({ key: `${file.name}-${Date.now()}-${Math.random()}`, name: file.name, error: null });
    uploads.value.push(entry);
    const body = new FormData();
    body.append("file", file);
    try {
      const response = await $api(`/task/task/${props.task.id}/attachments`, { method: "POST", body });
      files.value = [response.data, ...files.value];
      uploads.value = uploads.value.filter((item) => item !== entry);
      setCount(1);
    } catch (error) {
      entry.error = firstError(error, "Upload failed.");
    }
  }
  if (fileInput.value) fileInput.value.value = "";
};

const onDrop = (event) => {
  isDragging.value = false;
  if (canUpload.value) upload(event.dataTransfer?.files);
};

/** Images and PDFs open in a new tab; everything else downloads. */
const open = async (file) => {
  const viewer = file.is_inline ? window.open("", "_blank") : null;
  try {
    const blob = await $api(`/task/task/${props.task.id}/attachments/${file.id}/download`, {
      query: { inline: file.is_inline ? 1 : 0 },
      responseType: "blob",
    });
    const url = URL.createObjectURL(blob);
    if (viewer) {
      viewer.location.href = url;
    } else {
      const link = document.createElement("a");
      link.href = url;
      link.download = file.name;
      link.click();
    }
    setTimeout(() => URL.revokeObjectURL(url), 60000);
  } catch {
    viewer?.close();
    errorAlert("The file could not be opened. It may have been removed.");
  }
};

const remove = async (file) => {
  const result = await Swal.fire({
    title: `Remove “${file.name}”?`,
    text: "It will no longer be available on this task.",
    icon: "warning",
    showCancelButton: true,
    confirmButtonText: "<span style='color: #ffffff'>Remove</span>",
    cancelButtonText: "<span style='color: #ffffff'>Cancel</span>",
    confirmButtonColor: "#d33",
    cancelButtonColor: "#3085d6",
  });
  if (!result.isConfirmed) return;
  try {
    await $api(`/task/task/${props.task.id}/attachments/${file.id}`, { method: "DELETE" });
    files.value = files.value.filter((item) => item.id !== file.id);
    setCount(-1);
  } catch (error) {
    errorAlert(firstError(error, "Could not remove the file."));
  }
};

onMounted(load);
watch(() => props.task.id, load);
</script>

<template>
  <VCard :flat="props.compact" :variant="props.compact ? 'text' : undefined">
    <VCardItem v-if="!props.compact">
      <VCardTitle>Files</VCardTitle>
      <template #append>
        <VBtn v-if="canUpload" variant="tonal" size="small" prepend-icon="tabler-paperclip" @click="fileInput?.click()">Attach</VBtn>
      </template>
    </VCardItem>
    <VCardText :class="{ 'pa-0': props.compact }">
      <input ref="fileInput" type="file" multiple :accept="ACCEPT" class="d-none" @change="upload($event.target.files)">

      <div
        v-if="canUpload"
        class="drop-zone"
        :class="{ 'is-dragging': isDragging }"
        role="button"
        tabindex="0"
        @click="fileInput?.click()"
        @keydown.enter="fileInput?.click()"
        @dragover.prevent="isDragging = true"
        @dragleave.prevent="isDragging = false"
        @drop.prevent="onDrop"
      >
        <VIcon icon="tabler-cloud-upload" size="20" class="me-2" />
        <span>Drop files here or <span class="text-primary">browse</span></span>
        <span class="drop-hint text-caption text-disabled">PDF, Office, images, ZIP · up to 20 MB</span>
      </div>

      <div v-for="item in uploads" :key="item.key" class="file-row">
        <VIcon :icon="item.error ? 'tabler-alert-triangle' : 'tabler-loader-2'" :color="item.error ? 'error' : 'primary'" :class="{ spin: !item.error }" size="20" />
        <div class="min-w-0 flex-grow-1">
          <div class="text-body-2 text-truncate">{{ item.name }}</div>
          <div class="text-caption" :class="item.error ? 'text-error' : 'text-disabled'">{{ item.error ?? "Uploading…" }}</div>
        </div>
        <VBtn v-if="item.error" icon variant="text" size="x-small" aria-label="Dismiss" @click="uploads = uploads.filter((entry) => entry !== item)">
          <VIcon icon="tabler-x" size="16" />
        </VBtn>
      </div>

      <div v-if="isLoading && !files.length" class="text-body-2 text-disabled py-2">Loading files…</div>
      <div v-else-if="!files.length && !uploads.length" class="text-body-2 text-disabled py-2">No files yet.</div>

      <div v-for="file in files" :key="file.id" class="file-row">
        <VAvatar :color="iconOf(file)[1]" variant="tonal" rounded size="34">
          <VIcon :icon="iconOf(file)[0]" size="20" />
        </VAvatar>
        <div class="min-w-0 flex-grow-1">
          <button type="button" class="file-name text-body-2 text-truncate" :title="file.name" @click="open(file)">{{ file.name }}</button>
          <div class="text-caption text-disabled text-truncate">
            {{ formatSize(file.size) }} · {{ file.uploadedBy?.name ?? "Former user" }} ·
            <span>
              {{ timeAgo(file.created_at) }}
              <VTooltip activator="parent">{{ formatDateTime(file.created_at) }}</VTooltip>
            </span>
          </div>
        </div>
        <VBtn icon variant="text" size="x-small" :aria-label="file.is_inline ? 'Open' : 'Download'" @click="open(file)">
          <VIcon :icon="file.is_inline ? 'tabler-external-link' : 'tabler-download'" size="16" />
        </VBtn>
        <VBtn v-if="file.abilities?.delete" icon variant="text" size="x-small" color="error" aria-label="Remove file" @click="remove(file)">
          <VIcon icon="tabler-trash" size="16" />
        </VBtn>
      </div>
    </VCardText>
  </VCard>
</template>

<style scoped>
.drop-zone {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  border: 1px dashed rgba(var(--v-border-color), 0.35);
  border-radius: 8px;
  color: rgba(var(--v-theme-on-surface), 0.7);
  cursor: pointer;
  font-size: 0.8125rem;
  gap: 4px;
  margin-block-end: 8px;
  padding-block: 10px;
  padding-inline: 12px;
  transition: background 0.15s, border-color 0.15s;
}

.drop-zone:hover,
.drop-zone.is-dragging {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.05);
}

.drop-hint {
  margin-inline-start: auto;
  white-space: nowrap;
}

.file-row {
  display: flex;
  align-items: center;
  gap: 10px;
  padding-block: 6px;
}

.file-name {
  display: block;
  max-inline-size: 100%;
  border: 0;
  background: none;
  color: rgba(var(--v-theme-on-surface), 0.87);
  font-weight: 500;
  padding: 0;
  text-align: start;
}

.file-name:hover {
  color: rgb(var(--v-theme-primary));
  text-decoration: underline;
}

.spin {
  animation: spin 1s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}
</style>
