// How each integration status from the API is shown.
export const INTEGRATION_STATUS = {
  configured: { label: "Configured", short: "Ready to use", color: "success", icon: "tabler-circle-check" },
  incomplete: { label: "Incomplete", short: "Some fields missing", color: "warning", icon: "tabler-alert-circle" },
  off: { label: "Turned off", short: "Turned off", color: "secondary", icon: "tabler-power" },
  not_configured: { label: "Not set up", short: "Not set up", color: "secondary", icon: "tabler-circle-dashed" },
};
