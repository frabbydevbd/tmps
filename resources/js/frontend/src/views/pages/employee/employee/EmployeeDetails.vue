<script setup>
import UserProfileHeader from "@/views/pages/employee/employee/profile/UserProfileHeader.vue";
import { ref } from "vue";
import EmployeePersonal from "./personal/EmployeePersonal.vue";

const activeTab = ref("personal");

const tabs = [
  {
    title: "Personal",
    icon: "tabler-id-badge-2",
    tab: "personal",
  },
  {
    title: "Job",
    icon: "tabler-users",
    tab: "teams",
  },
  {
    title: "Address",
    icon: "tabler-layout-grid",
    tab: "projects",
  },
  {
    title: "Eduction",
    icon: "tabler-link",
    tab: "connections",
  },
  {
    title: "Access",
    icon: "tabler-link",
    tab: "access",
  },
];
</script>

<template>
  <div>
    <UserProfileHeader />
    <v-row class="mt-5">
      <v-col cols="12" md="4">
        <v-card>
          <v-card-text>
            Lorem ipsum dolor sit amet consectetur adipisicing elit. Sapiente
            quo neque voluptatibus eum odio, aperiam quaerat natus tenetur quas
            beatae.
          </v-card-text>
        </v-card>
      </v-col>
      <v-col cols="12" md="8">
        <VTabs v-model="activeTab" class="v-tabs-pill">
          <VTab v-for="item in tabs" :key="item.icon" :value="item.tab">
            <VIcon size="20" start :icon="item.icon" />
            {{ item.title }}
          </VTab>
        </VTabs>

        <VWindow
          v-model="activeTab"
          class="mt-5 disable-tab-transition"
          :touch="false"
        >
          <VWindowItem value="personal">
            <EmployeePersonal />
          </VWindowItem>
        </VWindow>
      </v-col>
    </v-row>
  </div>
</template>
