import "vite/client";
import type { ToastSeverity } from "@/Composables/useToast";

export type AuthUser = {
  id: number;
  uuid: string;
  name: string;
  email: string;
  gender: string;
  /** Jetstream adds both of these on the way out; they are not model columns. */
  two_factor_enabled: boolean;
  profile_photo_url?: string;
};

export type InertiaProps = {
  pagePermissions: {
    canAdmin?: true;
    canEditSettings?: true;
  };
  shiftAvailability: {
    timezone: string;
    duration: number;
    period: App.Enums.DBPeriod;
    releasedDaily: boolean;
    weekDayRelease: "SUN" | "MON" | "TUE" | "WED" | "THU" | "FRI" | "SAT";
    systemShiftStartHour: number;
    systemShiftEndHour: number;
  };
  /** The day calendars start their week on, as Date.getDay() numbers it: 0 is Sunday. A site setting. */
  weekStartsOn: number;
  enableUserAvailability?: boolean;
  needsToUpdateAvailability?: boolean;
  /** Admins only, and only while user availability is enabled. */
  assignmentIssueCount?: number;
  enableUserLocationChoices?: boolean;
  shiftRemoveConfirmMessage?: string;
  isUnrestricted?: true;
  auth: {
    user: AuthUser;
  }
};

export interface Flash {
  title?: string;
  message?: string | undefined;
  position?: "top" | "bottom" | "center";
  /** Set by `SetUserPasswordController`, read on the login page. */
  setPassword?: string;
  /** Jetstream hands the plain-text API token back exactly once, here. */
  token?: string;
  /* @deprecated - Use message instead */
  banner?: string;
  /* @deprecated - Only use for 'success' messages */
  bannerStyle?: ToastSeverity extends string ? ToastSeverity : undefined;
}

export interface JetstreamProps {
  flash: Flash;
  canCreateTeams: boolean;
  canUpdateProfileInformation: boolean;
  canUpdatePassword: boolean;
  canManageTwoFactorAuthentication: boolean;
  hasAccountDeletionFeatures: boolean;
  hasApiFeatures: boolean;
  hasTeamFeatures: boolean;
  hasTermsAndPrivacyPolicyFeature: boolean;
  managesProfilePhotos: boolean;
  hasEmailVerification: boolean;
}


export interface Jetstream {
  jetstream: JetstreamProps;
}

/**
 * The shared props every Inertia page receives, plus whatever that page adds.
 *
 * `T` is an object rather than `object | unknown[]`: Inertia's own `PageProps`
 * is an index signature, and a union that can be an array does not satisfy it,
 * so `Page<AppPageProps>` had nothing valid to resolve to.
 */
export type AppPageProps<
  T extends Record<string, unknown> = Record<string, unknown>,
> = InertiaProps & Jetstream & T;
