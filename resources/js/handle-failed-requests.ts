import { router } from "@inertiajs/vue3";
import axios, { isAxiosError } from "axios";
import { Temporal } from "temporal-polyfill";
import { requestFailureMessage, responseFailureMessage } from "@/Utils/requestFailure";
import type useToast from "@/Composables/useToast";

/** Requests made together usually fail together, and need only one message. */
const REPEAT_WINDOW_MS = 3000;

/** Long enough to read why the page is about to change. */
const LOGIN_DELAY_MS = 3000;

/** The home page sends a guest on to the login page, and shows the dashboard to anyone still signed in. */
const openHomePage = () => window.location.assign("/");

/**
 * Tells the user when a request fails for a reason the page cannot explain: too many attempts,
 * an expired session, a server error or no connection. A 401 always means the user is no longer
 * signed in (a signed-in user who may not do something gets a 403), so that also opens the login page. Inertia sends its visits with the same
 * axios instance, so this covers form submissions as well as direct requests.
 *
 * Returns a function that stops handling them.
 */
export const handleFailedRequests = (
  toast: ReturnType<typeof useToast>,
  openLogin: () => void = openHomePage,
): (() => void) => {
  let loginTimer: ReturnType<typeof setTimeout> | undefined;
  let lastMessage: string | undefined;
  let lastShownAt = 0;

  const show = (message: string) => {
    if (message === lastMessage && Temporal.Now.instant().epochMilliseconds - lastShownAt < REPEAT_WINDOW_MS) return;
    lastMessage = message;
    lastShownAt = Temporal.Now.instant().epochMilliseconds;
    toast.error(message, "Sorry!", { life: 8000 });
  };

  const interceptor = axios.interceptors.response.use(
    (response) => response,
    (error: unknown) => {
      if (isAxiosError(error) && error.response?.status === 400) {
        if (error.response.data?.message?.startsWith("ENDPOINT UPDATED:")) {
          toast.error(
            "You are running an outdated version of the system. The browser will refresh in a few seconds to update.",
            "Uh Oh!",
            { group: "center" },
          );

          setTimeout(() => {
            window.location.reload();
          }, 3000);
        }
        return new Promise(() => {
        });
      }

      const message = requestFailureMessage(error);
      if (message) show(message);

      if (isAxiosError(error) && error.response?.status === 401 && !loginTimer) {
        loginTimer = setTimeout(() => {
          loginTimer = undefined;
          openLogin();
        }, LOGIN_DELAY_MS);
      }

      return Promise.reject(error);
    },
  );

  // Inertia opens an error page it does not recognise in a full-screen overlay. The message above
  // replaces it, except in development, where that overlay holds the details of a server error.
  const stopListening = router.on("invalid", (event) => {
    const { response } = event.detail;
    if (!responseFailureMessage(response)) return;
    if (import.meta.env.DEV && response.status >= 500) return;
    event.preventDefault();
  });

  return () => {
    clearTimeout(loginTimer);
    axios.interceptors.response.eject(interceptor);
    stopListening();
  };
};
