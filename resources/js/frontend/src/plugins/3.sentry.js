import * as Sentry from "@sentry/vue";
import { router } from "./1.router";

export default function (app) {
  const dsn = import.meta.env.VITE_SENTRY_DSN;

  // Skip in development or when DSN is not configured
  if (!dsn || import.meta.env.DEV) return;

  Sentry.init({
    app,
    dsn,
    environment: import.meta.env.MODE,
    release: import.meta.env.VITE_APP_VERSION ?? undefined,

    integrations: [
      // Traces every route navigation as a transaction
      Sentry.browserTracingIntegration({ router }),

      // Records a video-like replay of the user session when an error occurs
      Sentry.replayIntegration({
        maskAllText: false,
        blockAllMedia: false,
      }),
    ],

    // Capture 10% of transactions for performance monitoring
    tracesSampleRate: 0.1,

    // Capture replays for 5% of sessions, 100% on error
    replaysSessionSampleRate: 0.05,
    replaysOnErrorSampleRate: 1.0,

    // Do not send errors from localhost or for expected HTTP errors
    beforeSend(event, hint) {
      if (window.location.hostname === "localhost") return null;

      const ignoredStatuses = [400, 422, 429, 403];
      const error = hint?.originalException;
      const status =
        error?.response?.status ??
        error?.status ??
        event?.extra?.status;

      if (status && ignoredStatuses.includes(status)) return null;

      return event;
    },
  });
}
