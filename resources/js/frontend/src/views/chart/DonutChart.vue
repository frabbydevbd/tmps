<script setup>
import { useFontScale } from '@/composables/useFontScale'
const { scalePx } = useFontScale()
import { useTheme } from "vuetify";

const props = defineProps({
  barSeries: {
    type: Array,
    required: true,
  },
  total: {
    type: Number,
    default: () => 0,
  },
  height: {
    type: Number,
    default: () => 255,
  },
  colors: {
    type: Array,
    default: () => [],
  },
  labels: {
    type: Array,
    default: () => [],
  },
});

const vuetifyTheme = useTheme();
const chartOptions = computed(() => {
  const currentTheme = vuetifyTheme.current.value.colors;

  return {
    chart: { type: "donut" },
    labels: props.labels,
    colors:
      props.colors.length > 0
        ? props.colors.map((c) => {
            return currentTheme[c] || currentTheme.primary;
          })
        : [currentTheme.success, currentTheme.info, currentTheme.warning],
    stroke: { lineCap: "round" },
    dataLabels: { enabled: true, formatter: (v) => `${Math.round(v)}%` },
    legend: {
      position: "bottom",
      labels: { colors: currentTheme.secondary },
    },
    tooltip: { theme: false },
    plotOptions: {
      pie: {
        donut: {
          size: "65%",
          labels: {
            show: true,
            name: { offsetY: 20 },
            value: {
              fontWeight: 600,
              color: currentTheme.primary,
              offsetY: -20,
              formatter(val) {
                return `${Number.parseInt(val)}`;
              },
            },
            total: {
              show: true,
              showAlways: true,
              color: currentTheme.secondary,
              fontSize: "1rem",
              label: "Total",
              formatter() {
                return props.total;
              },
            },
          },
        },
      },
    },
  };
});
</script>

<template>
  <VueApexCharts
    :key="barSeries"
    type="donut"
    :height="height"
    :options="chartOptions"
    :series="barSeries"
  />
</template>
