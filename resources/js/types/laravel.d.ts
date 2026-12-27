declare namespace App.Data {
  export type AdminUserData = {
    id: number;
    name: string;
  };
  export type AssignmentIssueCountsData = {
    open: number;
    next_7_days: number;
  };
  export type AssignmentIssueData = {
    id: number;
    reason: App.Enums.AssignmentIssueReason;
    reason_label: string;
    shift_date: string;
    start_time: TwentyFourHourTime;
    end_time: TwentyFourHourTime;
    shift_id: number;
    location_name: string;
    volunteer_id: number;
    volunteer_name: string;
    volunteer_email: string;
    volunteer_phone: string;
    holiday_start?: string;
    holiday_end?: string;
    holiday_description?: string;
    assignment_source?: App.Enums.AssignmentSource;
    assignment_source_label?: string;
    assigned_by_name?: string;
    other_volunteers: string[];
  };
  export type AvailabilityData = {
    day_monday?: Array<App.Enums.AvailabilityHours>;
    day_tuesday?: Array<App.Enums.AvailabilityHours>;
    day_wednesday?: Array<App.Enums.AvailabilityHours>;
    day_thursday?: Array<App.Enums.AvailabilityHours>;
    day_friday?: Array<App.Enums.AvailabilityHours>;
    day_saturday?: Array<App.Enums.AvailabilityHours>;
    day_sunday?: Array<App.Enums.AvailabilityHours>;
    num_mondays: number;
    num_tuesdays: number;
    num_wednesdays: number;
    num_thursdays: number;
    num_fridays: number;
    num_saturdays: number;
    num_sundays: number;
    comments?: string;
  };
  export type AvailableShiftMetaData = {
    volunteer_count: number;
    max_allowed: number;
    has_availability: boolean;
  };
  export type AvailableShiftsData = {
    shifts: { [date: string]: { [shift_id: number]: App.Data.UserShiftData[] } };
    freeShifts: { [date: string]: App.Data.AvailableShiftMetaData };
    locations: Array<App.Data.LocationData>;
    maxDateReservation: string;
  };
  export type DayShiftsData = {
    freeShifts: { [date: string]: App.Data.AvailableShiftMetaData };
    locations: Array<App.Data.LocationData>;
    maxDateReservation: string;
  };
  export type EmailPlaceholderData = {
    key: string;
    label: string;
    description: string;
    type: string;
    category: string;
    value?: string;
    parent?: string;
    collection?: string;
    item?: string;
  };
  export type EmailSendPreviewData = {
    sends_at: string;
    sends_at_label: string;
    period_start: string;
    period_end: string;
    period_label: string;
    enabled: boolean;
    recipients: Array<App.Data.EmailSendPreviewRecipientData>;
    disabled_volunteers: Array<App.Data.EmailSendPreviewRecipientData>;
    on_holiday: Array<App.Data.EmailSendPreviewRecipientData>;
    opted_out: Array<App.Data.EmailSendPreviewRecipientData>;
    already_emailed: Array<App.Data.EmailSendPreviewRecipientData>;
  };
  export type EmailSendPreviewRecipientData = {
    name: string;
    email: string;
    assignment_count: number;
  };
  export type EmailTemplateData = {
    id: number;
    key: string;
    name: string;
    subject: string;
    body: string;
    description?: string;
    is_system: boolean;
    updated_at: string;
    placeholders: Array<App.Data.EmailPlaceholderData>;
    trigger?: App.Data.EmailTemplateTriggerData;
    recipients?: App.Data.EmailTemplateRecipientData;
  };
  export type EmailTemplateListData = {
    id: number;
    key: string;
    name: string;
    subject: string;
    description?: string;
    is_system: boolean;
    updated_at: string;
    trigger?: App.Data.EmailTemplateTriggerData;
    recipients?: App.Data.EmailTemplateRecipientData;
  };
  export type EmailTemplateRecipientData = {
    summary: string;
  };
  export type EmailTemplateTriggerData = {
    type: App.Enums.EmailTemplateTriggerType;
    enabled: boolean;
    summary: string;
  };
  export type ExtendedUserData = {
    id: number;
    name: string;
    gender?: "male" | "female" | undefined;
    mobile_phone?: string;
    email?: string;
    marital_status?: App.Enums.MaritalStatus;
    appointment?: App.Enums.Appointment;
    serving_as?: App.Enums.ServingAs;
    responsible_brother?: boolean;
    birth_year?: number;
    shift_id?: number;
    shift_date?: string;
    last_shift_date?: string;
    last_shift_start_time?: string;
    last_location_name?: string;
    num_sundays?: number;
    num_mondays?: number;
    num_tuesdays?: number;
    num_wednesdays?: number;
    num_thursdays?: number;
    num_fridays?: number;
    num_saturdays?: number;
    filled_sundays?: number;
    filled_mondays?: number;
    filled_tuesdays?: number;
    filled_wednesdays?: number;
    filled_thursdays?: number;
    filled_fridays?: number;
    filled_saturdays?: number;
    availability_comments?: string;
    is_on_holiday?: boolean;
    roster_locations?: Array<App.Data.IdAndNameData>;
  };
  export type FailedJobData = {
    uuid: string;
    name: string;
    queue: string;
    failed_at: string;
    error_summary: string;
    error: string;
    recipient?: string;
    notification_log_id?: number;
  };
  export type FilledShiftData = {
    date: IsoDate;
    shifts_filled: number;
    shifts_available: number;
  };
  export type IdAndNameData = {
    id: number;
    name: string;
  };
  export type LocationAdminData = {
    id?: number;
    name: string;
    description?: string;
    clean_description?: string;
    min_volunteers?: number;
    max_volunteers?: number;
    requires_brother: boolean;
    latitude?: number;
    longitude?: number;
    is_enabled: boolean;
    sort_order?: number;
    shifts: Array<App.Data.ShiftAdminData>;
  };
  export type LocationChoiceData = {
    id: number;
    name: string;
  };
  export type LocationData = {
    id: number;
    name: string;
    description?: string;
    min_volunteers: number;
    max_volunteers: number;
    requires_brother: boolean;
    shifts?: Array<App.Data.ShiftData>;
  };
  export type NotificationLogData = {
    id: number;
    type: string;
    type_label: string;
    channel: string;
    recipient?: string;
    recipient_name?: string;
    user_id?: number;
    subject?: string;
    status: App.Enums.NotificationStatus;
    status_label: string;
    is_stalled: boolean;
    attempts: number;
    error_summary?: string;
    error?: string;
    created_at: string;
    queued_at?: string;
    sent_at?: string;
    failed_at?: string;
    later_attempts: number;
    later_sent_at?: string;
    later_in_progress: boolean;
    can_resend: boolean;
    cannot_resend_reason?: string;
  };
  export type NotificationStatsData = {
    sent_last_10_minutes: number;
    sent_last_hour: number;
    sent_last_24_hours: number;
    failed_last_7_days: number;
    queued: number;
  };
  export type OutstandingReportsData = {
    shift_id: number;
    shift_date: IsoDate;
    start_time: TwentyFourHourTime;
    end_time: TwentyFourHourTime;
    requires_brother?: number;
    location_name?: string;
  };
  export type PendingJobData = {
    id: number;
    name: string;
    queue: string;
    state: "waiting" | "processing" | "delayed";
    attempts: number;
    queued_at: string;
    available_at: string;
    recipient?: string;
  };
  export type QueueStatusData = {
    healthy: boolean;
    summary?: string;
    problems: Array<string>;
    connection: string;
    waiting: number;
    processing: number;
    delayed: number;
    failed: number;
    oldest_waiting_since?: string;
    worker_last_ran_at?: string;
    scheduler_last_ran_at?: string;
  };
  export type ReportMetadataData = {
    shift_id: number;
    shift_time: string;
    location_id: number;
    location_name: string;
    submitted_by_id: number;
    submitted_by_name: string;
    submitted_by_email: string;
    submitted_by_phone: string;
    associates: { id:number;name:string };
  };
  export type ReportTagData = {
    id?: number;
    name: string;
    order_column?: number;
  };
  export type ReportsData = {
    id: number;
    shift_date?: string;
    placements_count?: number;
    videos_count?: number;
    requests_count?: number;
    comments?: string;
    shift_was_cancelled: boolean;
    tags: Array<{ id: number; name: { [lang: string]: string }; slug: { [lang: string]: string } }>;
    metadata?: App.Data.ReportMetadataData;
  };
  export type ShiftAdminData = {
    id?: number;
    location_id?: number;
    start_time: string;
    end_time: string;
    day_monday: boolean;
    day_tuesday: boolean;
    day_wednesday: boolean;
    day_thursday: boolean;
    day_friday: boolean;
    day_saturday: boolean;
    day_sunday: boolean;
    available_from?: string;
    available_to?: string;
    is_enabled: boolean;
  };
  export type ShiftData = {
    id: number;
    start_time: string;
    end_time: string;
    available_from?: string;
    available_to?: string;
    volunteers?: Array<App.Data.UserData>;
    location?: App.Data.LocationData;
    js_days: [boolean, boolean, boolean, boolean, boolean, boolean, boolean];
  };
  export type ShiftReminderSettingsData = {
    enabled: boolean;
    send_at: string;
    days_before: number;
  };
  export type SpouseAdminData = {
    id: number;
    name: string;
  };
  export type UserAdminData = {
    id: number;
    name: string;
    email: string;
    role: string;
    gender?: "male" | "female" | undefined;
    mobile_phone?: string;
    year_of_birth?: number;
    appointment?: App.Enums.Appointment;
    serving_as?: App.Enums.ServingAs;
    marital_status?: App.Enums.MaritalStatus;
    responsible_brother?: boolean;
    vacations?: Array<App.Data.UserVacationData>;
    availability?: App.Data.AvailabilityData;
    spouse?: App.Data.SpouseAdminData;
    selectedLocations?: Array<number>;
    is_enabled: boolean;
    is_unrestricted: boolean;
    has_logged_in: boolean;
    receives_notification_emails: boolean;
  };
  export type UserData = {
    name: string;
    id?: number;
    uuid?: string;
    gender: string;
    mobile_phone: string;
    email?: string;
    shift_id?: number;
    shift_date?: string;
    is_unrestricted?: boolean;
    last_shift_date?: string;
    last_shift_start_time?: TwentyFourHourTime;
  };
  export type UserShiftData = {
    volunteer_id: number;
    location_id: number;
    location_name: string;
    start_time: TwentyFourHourTime;
    end_time: TwentyFourHourTime;
    max_volunteers: number;
    available_from?: string;
    available_to?: string;
  };
  export type UserVacationData = {
    id?: number;
    start_date: string;
    end_date: string;
    description?: string;
  };
}
declare namespace App.Enums {
  export type Appointment = "elder" | "ministerial servant";
  export type AssignmentIssueReason = "holiday";
  export type AssignmentSource = "self" | "admin";
  export type AvailabilityHours = 0 | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 | 11 | 12 | 13 | 14 | 15 | 16 | 17 | 18 | 19 | 20 | 21 | 22 | 23;
  export type CacheKey = "total-users" | "total-locations" | "shift-filled-data" | "outstanding-reports" | "queue-heartbeat" | "scheduler-heartbeat" | "pending-assignment-activity";
  export type DBPeriod = "MONTH" | "MONTHS" | "WEEK" | "WEEKS";
  export type EmailTemplateTriggerType = "system" | "manual";
  export type MaritalStatus = "single" | "married" | "separated" | "divorced" | "widowed";
  export type NotificationStatus = "queued" | "sending" | "retrying" | "sent" | "failed" | "skipped";
  export type NotificationType = "shift-assignments-released" | "shift-reminder" | "user-account-created" | "password-reset" | "verify-email" | "team-invitation";
  export type Role = "admin" | "user";
  export type ServingAs = "field missionary" | "special pioneer" | "bethel family member" | "circuit overseer" | "regular pioneer" | "publisher";
}
declare namespace App.Settings {
  export type GeneralSettings = { siteName: string;
    allowedSettingsUsers: Array<number>;
    systemShiftStartHour: number;
    systemShiftEndHour: number;
    enableUserAvailability: boolean;
    enableUserLocationChoices: boolean;
    enableShiftRemoveConfirm: boolean;
    shiftRemoveConfirmMessage: string;
    weekStartsOn: number;
  };
}
