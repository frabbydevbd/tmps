<script setup>
import { useFontScale } from '@/composables/useFontScale'
const { scalePx } = useFontScale()
import { useTheme } from "vuetify";
import { hexToRgb } from "@layouts/utils";

const props = defineProps({
  color: {
    type: String,
    default: "primary",
  },
  barSeries: {
    type: Array,
    required: true,
  },
  height: {
    type: Number,
    default: 200,
  },
});

const vuetifyTheme = useTheme();
const series = props.barSeries;

const chartOptions = computed(() => {
  const currentTheme = vuetifyTheme.current.value.colors;
  const variableTheme = vuetifyTheme.current.value.variables;

  return {
    chart: {
      sparkline: { enabled: true },
      parentHeightOffset: 0,
      type: "radialBar",
    },
    colors: [currentTheme[props.color]],
    plotOptions: {
      radialBar: {
        offsetY: 0,
        startAngle: -90,
        endAngle: 90,
        hollow: { size: "65%" },
        track: {
          strokeWidth: "45%",
          background: `rgba(${hexToRgb(String(variableTheme["border-color"]))},${variableTheme["border-opacity"]})`,
        },
        dataLabels: {
          name: { show: false },
          value: {
            fontSize: scalePx(22),
            color: `rgba(${hexToRgb(currentTheme["on-background"])},${variableTheme["high-emphasis-opacity"]})`,
            fontWeight: 600,
            offsetY: -5,
          },
        },
      },
    },
    grid: {
      show: false,
      padding: { bottom: 5 },
    },
    stroke: { lineCap: "round" },
    labels: ["Progress"],
    responsive: [
      {
        breakpoint: 1442,
        options: {
          chart: { height: 120 },
          plotOptions: {
            radialBar: {
              dataLabels: { value: { fontSize: scalePx(18) } },
              hollow: { size: "60%" },
            },
          },
        },
      },
      {
        breakpoint: 1025,
        options: {
          chart: { height: 136 },
          plotOptions: {
            radialBar: {
              hollow: { size: "65%" },
              dataLabels: { value: { fontSize: scalePx(18) } },
            },
          },
        },
      },
      {
        breakpoint: 769,
        options: {
          chart: { height: 120 },
          plotOptions: { radialBar: { hollow: { size: "55%" } } },
        },
      },
      {
        breakpoint: 426,
        options: {
          chart: { height: 145 },
          plotOptions: { radialBar: { hollow: { size: "65%" } } },
          dataLabels: { value: { offsetY: 0 } },
        },
      },
      {
        breakpoint: 376,
        options: {
          chart: { height: 105 },
          plotOptions: { radialBar: { hollow: { size: "60%" } } },
        },
      },
    ],
  };
});
</script>

<template>
  <VueApexCharts
    :options="chartOptions"
    :series="series"
    type="radialBar"
    :height="height"
  />
</template>
