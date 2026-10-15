<script setup>
import { useStorage } from '@vueuse/core'
import { PerfectScrollbar } from 'vue3-perfect-scrollbar'
import { useTheme } from 'vuetify'
import {
  staticPrimaryColor,
  staticPrimaryDarkenColor,
  themes as staticThemes,
} from '@/plugins/vuetify/theme'
import {
  Direction,
  Layout,
  Skins,
  Theme,
} from '@core/enums'
import { useConfigStore } from '@core/stores/config'
import horizontalLight from '@images/customizer-icons/horizontal-light.svg'
import {
  AppContentLayoutNav,
  ContentWidth,
} from '@layouts/enums'
import {
  cookieRef,
  namespaceConfig,
} from '@layouts/stores/config'
import { themeConfig } from '@themeConfig'
import borderSkin from '@images/customizer-icons/border-light.svg'
import collapsed from '@images/customizer-icons/collapsed-light.svg'
import compact from '@images/customizer-icons/compact-light.svg'
import defaultSkin from '@images/customizer-icons/default-light.svg'
import ltrSvg from '@images/customizer-icons/ltr-light.svg'
import rtlSvg from '@images/customizer-icons/rtl-light.svg'
import wideSvg from '@images/customizer-icons/wide-light.svg'

const isNavDrawerOpen = ref(false)
const configStore = useConfigStore()
const vuetifyTheme = useTheme()

const colors = [
  {
    main: staticPrimaryColor,
    darken: staticPrimaryDarkenColor,
  },
  {
    main: '#0D9394',
    darken: '#0C8485',
  },
  {
    main: '#FFB400',
    darken: '#E6A200',
  },
  {
    main: '#FF4C51',
    darken: '#E64449',
  },
  {
    main: '#16B1FF',
    darken: '#149FE6',
  },
]

const customPrimaryColor = ref('#663131')

// 👉 Text Color
const staticTextColor = staticThemes.light.colors['on-surface']

const textColorPresets = [
  { label: 'Black', value: '#000000' },
  { label: 'Near Black', value: '#1a1a1a' },
  { label: 'Charcoal', value: '#333333' },
  { label: 'Default', value: staticTextColor },
]

const cookieTextColor = cookieRef('lightThemeTextColor', staticTextColor)
const selectedTextColor = ref(cookieTextColor.value)
const customTextColor = ref(cookieTextColor.value)

const setTextColor = useDebounceFn(color => {
  selectedTextColor.value = color
  customTextColor.value = color
  cookieTextColor.value = color
  vuetifyTheme.themes.value.light.colors['on-surface'] = color
  vuetifyTheme.themes.value.light.colors['on-background'] = color
}, 100)

onMounted(() => {
  setTextColor(cookieTextColor.value)
})

// 👉 Text Opacity
const staticHighOpacity = staticThemes.light.variables['high-emphasis-opacity']
const staticMediumOpacity = staticThemes.light.variables['medium-emphasis-opacity']

const cookieHighOpacity = cookieRef('themeHighEmphasisOpacity', staticHighOpacity)
const cookieMediumOpacity = cookieRef('themeMediumEmphasisOpacity', staticMediumOpacity)

const highEmphasisOpacity = ref(Number(cookieHighOpacity.value))
const mediumEmphasisOpacity = ref(Number(cookieMediumOpacity.value))

const applyOpacity = () => {
  cookieHighOpacity.value = highEmphasisOpacity.value
  cookieMediumOpacity.value = mediumEmphasisOpacity.value
  vuetifyTheme.themes.value.light.variables['high-emphasis-opacity'] = highEmphasisOpacity.value
  vuetifyTheme.themes.value.dark.variables['high-emphasis-opacity'] = highEmphasisOpacity.value
  vuetifyTheme.themes.value.light.variables['medium-emphasis-opacity'] = mediumEmphasisOpacity.value
  vuetifyTheme.themes.value.dark.variables['medium-emphasis-opacity'] = mediumEmphasisOpacity.value
}

watch([highEmphasisOpacity, mediumEmphasisOpacity], useDebounceFn(applyOpacity, 100))

onMounted(applyOpacity)

// 👉 Font Size
const staticFontSize = 100 // 100% = browser default (16px)

const cookieFontSize = cookieRef('themeFontSize', staticFontSize)
const fontSize = ref(Number(cookieFontSize.value))

const applyFontSize = () => {
  cookieFontSize.value = fontSize.value
  document.documentElement.style.fontSize = `${fontSize.value}%`
  document.documentElement.style.setProperty('--font-scale', fontSize.value / 100)
}

watch(fontSize, useDebounceFn(applyFontSize, 100))

onMounted(applyFontSize)

watch(() => configStore.theme, () => {
  const cookiePrimaryColor = cookieRef(`${ vuetifyTheme.name.value }ThemePrimaryColor`, null).value
  if (cookiePrimaryColor && !colors.some(color => color.main === cookiePrimaryColor))
    customPrimaryColor.value = cookiePrimaryColor
}, { immediate: true })

const setPrimaryColor = useDebounceFn(color => {
  vuetifyTheme.themes.value[vuetifyTheme.name.value].colors.primary = color.main
  vuetifyTheme.themes.value[vuetifyTheme.name.value].colors['primary-darken-1'] = color.darken
  cookieRef(`${ vuetifyTheme.name.value }ThemePrimaryColor`, null).value = color.main
  cookieRef(`${ vuetifyTheme.name.value }ThemePrimaryDarkenColor`, null).value = color.darken
  useStorage(namespaceConfig('initial-loader-color'), null).value = color.main
}, 100)

const themeMode = computed(() => {
  return [
    {
      bgImage: 'tabler-sun',
      value: Theme.Light,
      label: 'Light',
    },
    {
      bgImage: 'tabler-moon-stars',
      value: Theme.Dark,
      label: 'Dark',
    },
    {
      bgImage: 'tabler-device-desktop-analytics',
      value: Theme.System,
      label: 'System',
    },
  ]
})

const themeSkin = computed(() => {
  return [
    {
      bgImage: defaultSkin,
      value: Skins.Default,
      label: 'Default',
    },
    {
      bgImage: borderSkin,
      value: Skins.Bordered,
      label: 'Bordered',
    },
  ]
})

const currentLayout = ref(configStore.isVerticalNavCollapsed ? 'collapsed' : configStore.appContentLayoutNav)

const layouts = computed(() => {
  return [
    {
      bgImage: defaultSkin,
      value: Layout.Vertical,
      label: 'Vertical',
    },
    {
      bgImage: collapsed,
      value: Layout.Collapsed,
      label: 'Collapsed',
    },
    {
      bgImage: horizontalLight,
      value: Layout.Horizontal,
      label: 'Horizontal',
    },
  ]
})

watch(currentLayout, () => {
  if (currentLayout.value === 'collapsed') {
    configStore.isVerticalNavCollapsed = true
    configStore.appContentLayoutNav = AppContentLayoutNav.Vertical
  } else {
    configStore.isVerticalNavCollapsed = false
    configStore.appContentLayoutNav = currentLayout.value
  }
})
watch(() => configStore.isVerticalNavCollapsed, () => {
  currentLayout.value = configStore.isVerticalNavCollapsed ? 'collapsed' : configStore.appContentLayoutNav
})

const contentWidth = computed(() => {
  return [
    {
      bgImage: compact,
      value: ContentWidth.Boxed,
      label: 'Compact',
    },
    {
      bgImage: wideSvg,
      value: ContentWidth.Fluid,
      label: 'Wide',
    },
  ]
})

const currentDir = ref(configStore.isAppRTL ? 'rtl' : 'ltr')

const direction = computed(() => {
  return [
    {
      bgImage: ltrSvg,
      value: Direction.Ltr,
      label: 'Left to right',
    },
    {
      bgImage: rtlSvg,
      value: Direction.Rtl,
      label: 'Right to left',
    },
  ]
})

watch(currentDir, () => {
  if (currentDir.value === 'rtl')
    configStore.isAppRTL = true
  else
    configStore.isAppRTL = false
})

const isCookieHasAnyValue = ref(false)
// const { locale } = useI18n({ useScope: 'global' })

const isActiveLangRTL = computed(() => {
  const lang = themeConfig.app.i18n.langConfig.find(l => l.i18nLang === locale.value)

  return lang?.isRTL ?? false
})

watch([
  () => vuetifyTheme.current.value.colors.primary,
  configStore.$state,
  fontSize,
  // locale,
], () => {
  const initialConfigValue = [
    staticPrimaryColor,
    staticPrimaryColor,
    staticTextColor,
    staticHighOpacity,
    staticMediumOpacity,
    staticFontSize,
    themeConfig.app.theme,
    themeConfig.app.skin,
    themeConfig.verticalNav.isVerticalNavSemiDark,
    themeConfig.verticalNav.isVerticalNavCollapsed,
    themeConfig.app.contentWidth,
    // isActiveLangRTL.value,
    themeConfig.app.contentLayoutNav,
  ]

  const themeConfigValue = [
    vuetifyTheme.themes.value.light.colors.primary,
    vuetifyTheme.themes.value.dark.colors.primary,
    vuetifyTheme.themes.value.light.colors['on-surface'],
    vuetifyTheme.themes.value.light.variables['high-emphasis-opacity'],
    vuetifyTheme.themes.value.light.variables['medium-emphasis-opacity'],
    fontSize.value,
    configStore.theme,
    configStore.skin,
    configStore.isVerticalNavSemiDark,
    configStore.isVerticalNavCollapsed,
    configStore.appContentWidth,
    configStore.isAppRTL,
    configStore.appContentLayoutNav,
  ]

  currentDir.value = configStore.isAppRTL ? 'rtl' : 'ltr'
  isCookieHasAnyValue.value = JSON.stringify(themeConfigValue) !== JSON.stringify(initialConfigValue)
}, {
  deep: true,
  immediate: true,
})

const resetCustomizer = async () => {
  if (isCookieHasAnyValue.value) {
    vuetifyTheme.themes.value.light.colors.primary = staticPrimaryColor
    vuetifyTheme.themes.value.dark.colors.primary = staticPrimaryColor
    vuetifyTheme.themes.value.light.colors['primary-darken-1'] = staticPrimaryDarkenColor
    vuetifyTheme.themes.value.dark.colors['primary-darken-1'] = staticPrimaryDarkenColor
    configStore.theme = themeConfig.app.theme
    configStore.skin = themeConfig.app.skin
    configStore.isVerticalNavSemiDark = themeConfig.verticalNav.isVerticalNavSemiDark
    configStore.appContentLayoutNav = themeConfig.app.contentLayoutNav
    configStore.appContentWidth = themeConfig.app.contentWidth
    // configStore.isAppRTL = isActiveLangRTL.value
    configStore.isVerticalNavCollapsed = themeConfig.verticalNav.isVerticalNavCollapsed
    useStorage(namespaceConfig('initial-loader-color'), null).value = staticPrimaryColor
    currentLayout.value = themeConfig.app.contentLayoutNav
    cookieRef('lightThemePrimaryColor', null).value = null
    cookieRef('darkThemePrimaryColor', null).value = null
    cookieRef('lightThemePrimaryDarkenColor', null).value = null
    cookieRef('darkThemePrimaryDarkenColor', null).value = null
    vuetifyTheme.themes.value.light.colors['on-surface'] = staticTextColor
    vuetifyTheme.themes.value.light.colors['on-background'] = staticTextColor
    selectedTextColor.value = staticTextColor
    customTextColor.value = staticTextColor
    cookieRef('lightThemeTextColor', null).value = null
    vuetifyTheme.themes.value.light.variables['high-emphasis-opacity'] = staticHighOpacity
    vuetifyTheme.themes.value.dark.variables['high-emphasis-opacity'] = staticHighOpacity
    vuetifyTheme.themes.value.light.variables['medium-emphasis-opacity'] = staticMediumOpacity
    vuetifyTheme.themes.value.dark.variables['medium-emphasis-opacity'] = staticMediumOpacity
    highEmphasisOpacity.value = Number(staticHighOpacity)
    mediumEmphasisOpacity.value = Number(staticMediumOpacity)
    cookieRef('themeHighEmphasisOpacity', null).value = null
    cookieRef('themeMediumEmphasisOpacity', null).value = null
    fontSize.value = staticFontSize
    document.documentElement.style.fontSize = `${staticFontSize}%`
    document.documentElement.style.setProperty('--font-scale', 1)
    cookieRef('themeFontSize', null).value = null
    await nextTick()
    isCookieHasAnyValue.value = false
    customPrimaryColor.value = '#ffffff'
  }
}
</script>

<template>
  <div class="d-lg-block d-none">
    <VBtn
      icon
      class="app-customizer-toggler rounded-s-lg rounded-0"
      style="z-index: 1001;"
      @click="isNavDrawerOpen = true"
    >
      <VIcon
        size="22"
        icon="tabler-settings"
      />
    </VBtn>

    <VNavigationDrawer
      v-model="isNavDrawerOpen"
      temporary
      touchless
      border="none"
      location="end"
      width="400"
      elevation="10"
      :scrim="false"
      class="app-customizer"
    >
      <!-- 👉 Header -->
      <div class="customizer-heading d-flex align-center justify-space-between">
        <div>
          <h6 class="text-h6">
            Theme Customizer
          </h6>
          <p class="text-body-2 mb-0">
            Customize & Preview in Real Time
          </p>
        </div>

        <div class="d-flex align-center gap-1">
          <VBtn
            icon
            variant="text"
            size="small"
            color="medium-emphasis"
            @click="resetCustomizer"
          >
            <VBadge
              v-show="isCookieHasAnyValue"
              dot
              color="error"
              offset-x="-29"
              offset-y="-14"
            />

            <VIcon
              size="24"
              color="high-emphasis"
              icon="tabler-refresh"
            />
          </VBtn>

          <VBtn
            icon
            variant="text"
            color="medium-emphasis"
            size="small"
            @click="isNavDrawerOpen = false"
          >
            <VIcon
              icon="tabler-x"
              color="high-emphasis"
              size="24"
            />
          </VBtn>
        </div>
      </div>

      <VDivider />

      <PerfectScrollbar
        tag="ul"
        :options="{ wheelPropagation: false }"
      >
        <!-- SECTION Theming -->
        <CustomizerSection
          title="Theming"
          :divider="false"
        >
          <!-- 👉 Primary Color -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-h6">
              Primary Color
            </h6>

            <div
              class="d-flex app-customizer-primary-colors"
              style="column-gap: 0.75rem; margin-block-start: 2px;"
            >
              <div
                v-for="color in colors"
                :key="color.main"
                style="
              border-radius: 0.375rem;
              outline: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
              padding-block: 0.5rem;
              padding-inline: 0.625rem;"
                class="primary-color-wrapper cursor-pointer"
                :class="vuetifyTheme.current.value.colors.primary === color.main ? 'active' : ''"
                :style="vuetifyTheme.current.value.colors.primary === color.main ? `outline-color: ${color.main}; outline-width:2px;` : `--v-color:${color.main}`"
                @click="setPrimaryColor(color)"
              >
                <div
                  style="border-radius: 0.375rem;block-size: 2.125rem; inline-size: 1.8938rem;"
                  :style="{ backgroundColor: color.main }"
                />
              </div>

              <div
                class="primary-color-wrapper cursor-pointer d-flex align-center"
                style="
              border-radius: 0.375rem;
              outline: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
              padding-block: 0.5rem;
              padding-inline: 0.625rem;"
                :class="vuetifyTheme.current.value.colors.primary === customPrimaryColor ? 'active' : ''"
                :style="vuetifyTheme.current.value.colors.primary === customPrimaryColor ? `outline-color: ${customPrimaryColor}; outline-width:2px;` : ''"
              >
                <VBtn
                  icon
                  size="30"
                  :color="vuetifyTheme.current.value.colors.primary === customPrimaryColor ? customPrimaryColor : $vuetify.theme.current.dark ? '#8692d029' : '#4b465c29'"
                  variant="flat"
                  style="border-radius: 0.375rem;"
                >
                  <VIcon
                    size="20"
                    icon="tabler-color-picker"
                    :color="vuetifyTheme.current.value.colors.primary === customPrimaryColor ? 'rgb(var(--v-theme-on-primary))' : ''"
                  />
                </VBtn>

                <VMenu
                  activator="parent"
                  :close-on-content-click="false"
                >
                  <VList>
                    <VListItem>
                      <VColorPicker
                        v-model="customPrimaryColor"
                        mode="hex"
                        :modes="['hex']"
                        @update:model-value="setPrimaryColor({ main: customPrimaryColor, darken: customPrimaryColor })"
                      />
                    </VListItem>
                  </VList>
                </VMenu>
              </div>
            </div>
          </div>

          <!-- 👉 Text Color -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-h6">
              Text Color <span class="text-body-2 text-medium-emphasis">(Light Mode)</span>
            </h6>

            <div
              class="d-flex app-customizer-primary-colors"
              style="column-gap: 0.75rem; margin-block-start: 2px;"
            >
              <div
                v-for="preset in textColorPresets"
                :key="preset.value"
                style="
              border-radius: 0.375rem;
              outline: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
              padding-block: 0.5rem;
              padding-inline: 0.625rem;"
                class="primary-color-wrapper cursor-pointer"
                :title="preset.label"
                :class="selectedTextColor === preset.value ? 'active' : ''"
                :style="selectedTextColor === preset.value ? `outline-color: ${preset.value === '#000000' ? '#555' : preset.value}; outline-width:2px;` : ''"
                @click="setTextColor(preset.value)"
              >
                <div
                  style="border-radius: 0.375rem; block-size: 2.125rem; inline-size: 1.8938rem;"
                  :style="{ backgroundColor: preset.value }"
                />
              </div>

              <div
                class="primary-color-wrapper cursor-pointer d-flex align-center"
                style="
              border-radius: 0.375rem;
              outline: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
              padding-block: 0.5rem;
              padding-inline: 0.625rem;"
                :class="!textColorPresets.some(p => p.value === selectedTextColor) ? 'active' : ''"
                :style="!textColorPresets.some(p => p.value === selectedTextColor) ? `outline-color: ${selectedTextColor}; outline-width:2px;` : ''"
              >
                <VBtn
                  icon
                  size="30"
                  :color="!textColorPresets.some(p => p.value === selectedTextColor) ? selectedTextColor : $vuetify.theme.current.dark ? '#8692d029' : '#4b465c29'"
                  variant="flat"
                  style="border-radius: 0.375rem;"
                >
                  <VIcon
                    size="20"
                    icon="tabler-color-picker"
                    :color="!textColorPresets.some(p => p.value === selectedTextColor) ? 'rgb(var(--v-theme-on-primary))' : ''"
                  />
                </VBtn>

                <VMenu
                  activator="parent"
                  :close-on-content-click="false"
                >
                  <VList>
                    <VListItem>
                      <VColorPicker
                        v-model="customTextColor"
                        mode="hex"
                        :modes="['hex']"
                        @update:model-value="setTextColor(customTextColor)"
                      />
                    </VListItem>
                  </VList>
                </VMenu>
              </div>
            </div>
          </div>

          <!-- 👉 Text Opacity -->
          <div class="d-flex flex-column gap-3">
            <h6 class="text-h6">
              Text Opacity
            </h6>

            <!-- High Emphasis -->
            <div>
              <div class="d-flex justify-space-between align-center mb-1">
                <span class="text-sm">High Emphasis</span>
                <span class="text-sm text-medium-emphasis">{{ Math.round(highEmphasisOpacity * 100) }}%</span>
              </div>
              <div class="d-flex align-center gap-2">
                <VBtn
                  icon
                  size="x-small"
                  variant="tonal"
                  :disabled="highEmphasisOpacity <= 0.1"
                  @click="highEmphasisOpacity = Math.max(0.1, Number((highEmphasisOpacity - 0.05).toFixed(2)))"
                >
                  <VIcon
                    size="14"
                    icon="tabler-minus"
                  />
                </VBtn>

                <VSlider
                  v-model="highEmphasisOpacity"
                  :min="0.1"
                  :max="1"
                  :step="0.05"
                  hide-details
                  class="flex-grow-1"
                />

                <VBtn
                  icon
                  size="x-small"
                  variant="tonal"
                  :disabled="highEmphasisOpacity >= 1"
                  @click="highEmphasisOpacity = Math.min(1, Number((highEmphasisOpacity + 0.05).toFixed(2)))"
                >
                  <VIcon
                    size="14"
                    icon="tabler-plus"
                  />
                </VBtn>
              </div>
            </div>

            <!-- Medium Emphasis -->
            <div>
              <div class="d-flex justify-space-between align-center mb-1">
                <span class="text-sm">Medium Emphasis</span>
                <span class="text-sm text-medium-emphasis">{{ Math.round(mediumEmphasisOpacity * 100) }}%</span>
              </div>
              <div class="d-flex align-center gap-2">
                <VBtn
                  icon
                  size="x-small"
                  variant="tonal"
                  :disabled="mediumEmphasisOpacity <= 0.1"
                  @click="mediumEmphasisOpacity = Math.max(0.1, Number((mediumEmphasisOpacity - 0.05).toFixed(2)))"
                >
                  <VIcon
                    size="14"
                    icon="tabler-minus"
                  />
                </VBtn>

                <VSlider
                  v-model="mediumEmphasisOpacity"
                  :min="0.1"
                  :max="1"
                  :step="0.05"
                  hide-details
                  class="flex-grow-1"
                />

                <VBtn
                  icon
                  size="x-small"
                  variant="tonal"
                  :disabled="mediumEmphasisOpacity >= 1"
                  @click="mediumEmphasisOpacity = Math.min(1, Number((mediumEmphasisOpacity + 0.05).toFixed(2)))"
                >
                  <VIcon
                    size="14"
                    icon="tabler-plus"
                  />
                </VBtn>
              </div>
            </div>
          </div>

          <!-- 👉 Font Size -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-h6">
              Font Size
            </h6>

            <div>
              <div class="d-flex justify-space-between align-center mb-1">
                <span class="text-sm text-medium-emphasis">
                  ~{{ Math.round(16 * fontSize / 100) }}px &nbsp;·&nbsp; all text scales together
                </span>
                <VChip
                  size="x-small"
                  :color="fontSize === staticFontSize ? 'secondary' : 'primary'"
                  variant="tonal"
                >
                  {{ fontSize }}%
                </VChip>
              </div>

              <div class="d-flex align-center gap-2">
                <VBtn
                  icon
                  size="x-small"
                  variant="tonal"
                  :disabled="fontSize <= 50"
                  @click="fontSize = Math.max(50, fontSize - 5)"
                >
                  <VIcon
                    size="14"
                    icon="tabler-minus"
                  />
                </VBtn>

                <VSlider
                  v-model="fontSize"
                  :min="50"
                  :max="200"
                  :step="5"
                  hide-details
                  class="flex-grow-1"
                />

                <VBtn
                  icon
                  size="x-small"
                  variant="tonal"
                  :disabled="fontSize >= 200"
                  @click="fontSize = Math.min(200, fontSize + 5)"
                >
                  <VIcon
                    size="14"
                    icon="tabler-plus"
                  />
                </VBtn>
              </div>

              <div class="d-flex justify-space-between align-center mt-1">
                <span class="text-xs text-disabled">50% · 8px</span>
                <VBtn
                  v-if="fontSize !== staticFontSize"
                  size="x-small"
                  variant="text"
                  color="primary"
                  class="text-xs pa-0"
                  style="min-width: auto; height: auto;"
                  @click="fontSize = staticFontSize"
                >
                  Reset to 100%
                </VBtn>
                <span
                  v-else
                  class="text-xs text-primary"
                >Default: 100%</span>
                <span class="text-xs text-disabled">200% · 32px</span>
              </div>
            </div>
          </div>

          <!-- 👉 Theme -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-h6">
              Theme
            </h6>

            <CustomRadiosWithImage
              :key="configStore.theme"
              v-model:selected-radio="configStore.theme"
              :radio-content="themeMode"
              :grid-column="{ cols: '4' }"
              class="customizer-skins"
            >
              <template #label="item">
                <span class="text-sm text-medium-emphasis mt-1">{{ item?.label }}</span>
              </template>

              <template #content="{ item }">
                <div
                  class="customizer-skins-icon-wrapper d-flex align-center justify-center py-3 w-100"
                  style="min-inline-size: 100%;"
                >
                  <VIcon
                    size="30"
                    :icon="item.bgImage"
                    color="high-emphasis"
                  />
                </div>
              </template>
            </CustomRadiosWithImage>
          </div>

          <!-- 👉 Skin -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-h6">
              Skins
            </h6>

            <CustomRadiosWithImage
              :key="configStore.skin"
              v-model:selected-radio="configStore.skin"
              :radio-content="themeSkin"
              :grid-column="{ cols: '4' }"
            >
              <template #label="item">
                <span class="text-sm text-medium-emphasis">{{ item?.label }}</span>
              </template>
            </CustomRadiosWithImage>
          </div>

          <!-- 👉 Semi Dark -->
          <div
            class="align-center justify-space-between"
            :class="vuetifyTheme.global.name.value === 'light' && configStore.appContentLayoutNav === AppContentLayoutNav.Vertical ? 'd-flex' : 'd-none'"
          >
            <VLabel
              for="customizer-semi-dark"
              class="text-h6 text-high-emphasis"
            >
              Semi Dark Menu
            </VLabel>

            <div>
              <VSwitch
                id="customizer-semi-dark"
                v-model="configStore.isVerticalNavSemiDark"
                class="ms-2"
              />
            </div>
          </div>
        </CustomizerSection>
        <!-- !SECTION -->

        <!-- SECTION LAYOUT -->
        <CustomizerSection title="Layout">
          <!-- 👉 Layouts -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-base font-weight-medium">
              Layout
            </h6>

            <CustomRadiosWithImage
              :key="currentLayout"
              v-model:selected-radio="currentLayout"
              :radio-content="layouts"
              :grid-column="{ cols: '4' }"
            >
              <template #label="item">
                <span class="text-sm text-medium-emphasis">{{ item.label }}</span>
              </template>
            </CustomRadiosWithImage>
          </div>

          <!-- 👉 Content Width -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-base font-weight-medium">
              Content
            </h6>

            <CustomRadiosWithImage
              :key="configStore.appContentWidth"
              v-model:selected-radio="configStore.appContentWidth"
              :radio-content="contentWidth"
              :grid-column="{ cols: '4' }"
            >
              <template #label="item">
                <span class="text-sm text-medium-emphasis">{{ item.label }}</span>
              </template>
            </CustomRadiosWithImage>
          </div>

          <!-- 👉 Direction -->
          <div class="d-flex flex-column gap-2">
            <h6 class="text-base font-weight-medium">
              Direction
            </h6>

            <CustomRadiosWithImage
              :key="currentDir"
              v-model:selected-radio="currentDir"
              :radio-content="direction"
              :grid-column="{ cols: '4' }"
            >
              <template #label="item">
                <span class="text-sm text-medium-emphasis">{{ item?.label }}</span>
              </template>
            </CustomRadiosWithImage>
          </div>
        </CustomizerSection>
        <!-- !SECTION -->
      </PerfectScrollbar>
    </VNavigationDrawer>
  </div>
</template>

<style lang="scss">
@use "@layouts/styles/mixins" as layoutMixins;

.app-customizer {
  &.v-navigation-drawer--temporary:not(.v-navigation-drawer--active) {
    transform: translateX(110%) !important;

    @include layoutMixins.rtl {
      transform: translateX(-110%) !important;
    }
  }

  .customizer-section {
    display: flex;
    flex-direction: column;
    padding: 1.5rem;
    gap: 1.5rem;
  }

  .customizer-heading {
    padding-block: 1rem;
    padding-inline: 1.5rem;
  }

  .custom-input-wrapper {
    .v-col {
      padding-inline: 10px;
    }

    .v-label.custom-input {
      border: none;
      color: rgb(var(--v-theme-on-surface));
      outline: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    }
  }

  .v-navigation-drawer__content {
    display: flex;
    flex-direction: column;
  }

  .v-label.custom-input.active {
    border-color: transparent;
    outline: 2px solid rgb(var(--v-theme-primary));
  }

  .v-label.custom-input:not(.active):hover {
    border-color: rgba(var(--v-border-color), 0.22);
  }

  .customizer-skins {
    .custom-input.active {
      .customizer-skins-icon-wrapper {
        background-color: rgba(var(--v-global-theme-primary), var(--v-selected-opacity));
      }
    }
  }

  .app-customizer-primary-colors {
    .primary-color-wrapper:not(.active) {
      &:hover {
        outline-color: rgba(var(--v-border-color), 0.22) !important;
      }
    }
  }
}

.app-customizer-toggler {
  position: fixed !important;
  inset-block-start: 20%;
  inset-inline-end: 0;
}
</style>
