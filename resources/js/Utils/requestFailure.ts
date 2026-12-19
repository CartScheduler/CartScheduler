import { isAxiosError, isCancel } from "axios";

interface FailedResponse {
  status: number;
  headers?: unknown;
}

const tooManyAttemptsMessage = (headers: unknown) => {
  const seconds = Number((headers as Record<string, unknown> | undefined)?.["retry-after"]);

  return seconds > 0
    ? `Too many attempts. Please try again in ${seconds} ${seconds === 1 ? "second" : "seconds"}.`
    : "Too many attempts. Please wait a moment and try again.";
};

/**
 * What to tell the user about a failure that has nothing to do with what they entered.
 * Any other response, such as a validation error, is for the page itself to explain.
 */
export const responseFailureMessage = ({ status, headers }: FailedResponse): string | undefined => {
  if (status === 401) return "You have been signed out. Taking you to the login page…";
  if (status === 429) return tooManyAttemptsMessage(headers);
  if (status === 419) return "Your session has expired. Please refresh the page.";
  if (status >= 500) return "Something went wrong on our side. Please try again.";
  return undefined;
};

/**
 * The message `handleFailedRequests()` shows for this error, if it shows one. Pages that show
 * their own message for a failed request check this first, so the user is not told twice.
 */
export const requestFailureMessage = (error: unknown): string | undefined => {
  if (!isAxiosError(error) || isCancel(error)) return undefined;
  if (error.response) return responseFailureMessage(error.response);
  // The browser aborts requests in flight when the user leaves the page.
  if (error.message === "Request aborted") return undefined;
  return "Could not reach the server. Check your connection and try again.";
};
