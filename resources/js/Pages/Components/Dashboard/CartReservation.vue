<script setup lang="ts">
import { usePage } from "@inertiajs/vue3";
import { breakpointsTailwind, useBreakpoints, useEventListener, useResizeObserver } from "@vueuse/core";
import { isSameDay } from "date-fns";
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from "vue";
import useLocationFilter from "@/Composables/useLocationFilter";
import useViewCarousel from "@/Composables/useViewCarousel";
import useViewSwitchButton from "@/Composables/useViewSwitchButton";
import useReservation from "@/Pages/Components/Dashboard/composables/useReservation";
import useRosteredLocations from "@/Pages/Components/Dashboard/composables/useRosteredLocations";
import useShiftMarkers from "@/Pages/Components/Dashboard/composables/useShiftMarkers";
import ShiftCalendarView from "@/Pages/Components/Dashboard/ShiftCalendarView.vue";
import ShiftTimelineView from "@/Pages/Components/Dashboard/ShiftTimelineView.vue";
import ViewSwitchHint from "@/Pages/Components/Dashboard/ViewSwitchHint.vue";
import { useGlobalState } from "@/store";

const page = usePage();

const shiftRemoveConfirmMessage = computed(() => page.props.shiftRemoveConfirmMessage);

const user = computed(() => page.props.auth.user);
const timezone = computed(() => page.props.shiftAvailability.timezone);

const {
  date,
  freeShifts,
  hasLoaded,
  isLoading,
  loadedDate,
  locations,
  maxReservationDate,
  serverDates,
  getShifts,
} = useLocationFilter(timezone);

const shiftMarkers = useShiftMarkers(serverDates);

const state = useGlobalState();
const shiftView = computed({
  get: () => state.value.shiftView,
  set: (value) => {
    state.value.shiftView = value;
  },
});

const {
  selectedShift,
  expandedAccordionPanelIndex,
  userShiftLocations,
  reservationWatch,
} = useRosteredLocations({ locations, date, serverDates, shiftMarkers, shiftView });

const { toggleReservation } = useReservation({ date, isLoading, getShifts, reservationWatch });

const showRemoveReservationModal = ref(false);
const pendingRemoval = ref<{ locationId: number; shiftId: number } | null>(null);

/**
 * Reserving is immediate; un-reserving asks first, when an admin has set a
 * confirmation message.
 *
 * Both views emit through here rather than each owning a prompt of its own —
 * the timeline reached the same action by a different route, and the setting
 * has to hold on whichever one the volunteer happens to be looking at.
 */
const requestToggleReservation = (locationId: number, shiftId: number, toggleOn: boolean) => {
  if (toggleOn || !shiftRemoveConfirmMessage.value) {
    void toggleReservation(locationId, shiftId, toggleOn);
    return;
  }

  pendingRemoval.value = { locationId, shiftId };
  showRemoveReservationModal.value = true;
};

const cancelRemoveReservation = () => {
  showRemoveReservationModal.value = false;
  pendingRemoval.value = null;
};

const confirmRemoveReservation = () => {
  if (pendingRemoval.value) {
    void toggleReservation(pendingRemoval.value.locationId, pendingRemoval.value.shiftId, false);
  }
  cancelRemoveReservation();
};

const isRestricted = computed(() => !page.props.isUnrestricted);

/**
 * True, once the loaded shift data matches the selected date — distinguishes
 * "still fetching" (spinner) from "genuinely unavailable" (fallback message)
 * in the shift detail views.
 */
const isShiftDataResolved = computed(() => isSameDay(loadedDate.value, date.value));

const breakpoints = useBreakpoints(breakpointsTailwind);
const isNotMobile = breakpoints.greaterOrEqual("sm");

onMounted(() => {
  void getShifts();
});

/**
 * Pane order, left to right. The index doubles as the carousel's scroll page,
 * so this is the single source of truth for where each view sits.
 *
 * The calendar leads because it is also the default in `store.ts`: landing on
 * the first pane means a first visit opens with no scroll offset to apply, and
 * the one direction available to swipe is the one that goes somewhere.
 */
const VIEWS = ["calendar", "list"] as const;

/** Names the page indicator's dots for screen readers. */
const VIEW_LABELS: Record<typeof VIEWS[number], string> = {
  calendar: "calendar view",
  list: "timeline view",
};

const track = useTemplateRef<HTMLElement>("track");
const isCarousel = computed(() => !isNotMobile.value);

const { isBuilt } = useViewCarousel({
  views: VIEWS,
  active: shiftView,
  track,
  isEnabled: isCarousel,
});

/** On mobile a view is rendered once built; on desktop only the active one is. */
const isViewRendered = (view: typeof VIEWS[number]) =>
  isCarousel.value ? isBuilt(view) : shiftView.value === view;

const panes = {
  calendar: useTemplateRef<HTMLElement>("calendarPane"),
  list: useTemplateRef<HTMLElement>("listPane"),
} as const;

/**
 * Height of the pane on screen, applied to the track — or the space left to the
 * bottom of the window, whichever is the greater.
 *
 * Both panes sit side by side in the track, so its natural height is the
 * taller of the two. Now that the page scrolls rather than the panes, that
 * would leave the shorter view trailing a screen of dead space to scroll
 * through. `items-start` keeps each pane at its own content height, and this
 * sizes the track to whichever one you are actually looking at.
 */
const trackHeight = ref<number>();

/** What the page holds below the track, in padding and borders on the way out. */
const spaceBelowTrack = (el: HTMLElement) => {
  let total = 0;
  for (let node = el.parentElement; node && node !== document.body; node = node.parentElement) {
    const style = getComputedStyle(node);
    total += (Number.parseFloat(style.paddingBottom) || 0) + (Number.parseFloat(style.borderBottomWidth) || 0);
  }
  return total;
};

const measureTrack = () => {
  if (!isCarousel.value) {
    trackHeight.value = undefined;
    return;
  }
  const pane = panes[shiftView.value].value;
  const el = track.value;
  if (!pane || !el) {
    return;
  }

  // The track is the only thing you can swipe, so a view shorter than the
  // window — a volunteer rostered onto nothing gets one — would leave the space
  // below it outside the carousel, and the gesture would only answer over the
  // notice itself. Filling the window keeps the whole page swipeable.
  //
  // Measured against the document rather than the viewport, so a scrolled page
  // reads the same as an unscrolled one, and less what the page keeps below the
  // track: the shell's pad that clears the indicator, and the layout's own
  // edges. Reading those off the ancestors rather than off a document height —
  // which never reports less than the window, so a short page would just read
  // its own answer back — leaves a view that fits with nothing to scroll.
  const documentTop = el.getBoundingClientRect().top + window.scrollY;
  const toWindowBottom = window.innerHeight - documentTop - spaceBelowTrack(el);

  trackHeight.value = Math.max(pane.scrollHeight, Math.round(toWindowBottom));
};

useResizeObserver([panes.calendar, panes.list], measureTrack);

// Where the track starts is the other half of the sum, and nothing about the
// panes says when that moves — the views above it can resize on their own, as
// they do when the shift data lands. The page's own height is what changes when
// they do. This settles in one further pass: the track's new height feeds back
// here, and the floor it produces is the same one.
useResizeObserver(document.body, measureTrack);

// The panes are as wide as the window, so the observers above already catch a
// change of width. A change of height — rotating, or the mobile URL bar sliding
// away — moves the floor without touching either.
useEventListener(window, "resize", measureTrack);

// `post` so the incoming pane has been rendered before it is measured — on the
// first switch to a view the carousel has only just built, it has no height yet.
watch([shiftView, isCarousel], () => void nextTick(measureTrack), { immediate: true, flush: "post" });

const { isSwitchButtonShown, hasChosen, setSwitchButtonShown } = useViewSwitchButton();

// Desktop has no carousel to swipe, so there the button is the only way across
// and the stored preference must not be allowed to take it away.
const showSwitchButton = computed(() => isNotMobile.value || isSwitchButtonShown.value);

/** The offer stands until it is answered, and only where swiping is possible. */
const isNoticeOffered = computed(() => isCarousel.value && !hasChosen.value);

/** True while the notice is open, so the view can lift the button out of the
  blur behind it. */
const isHintOpen = ref(false);

/**
 * Either answer settles the question, which is what takes the notice away.
 * The reset matters: answering unmounts the notice along with its link, and a
 * flag left true would leave the button lifted and inert for the session.
 */
const onHintChoice = (keep: boolean) => {
  setSwitchButtonShown(keep);
  isHintOpen.value = false;
};
</script>

<template>
  <!-- Collapses on desktop so the track is the page's direct child, as before. -->
  <!-- The bottom pad clears the fixed view indicator, which is out of flow and
    would otherwise sit over the end of whichever view is on screen. -->
  <div class="max-sm:flex max-sm:flex-col max-sm:gap-2 max-sm:pb-[calc(env(safe-area-inset-bottom)+2.5rem)] sm:contents">
    <!--
      Mobile: a snap carousel, so the two views can be swiped between. The browser
      owns the gesture, the axis locking and the momentum; all this component does
      is settle the state afterwards. `overflow-y-hidden` is required — setting
      one axis to `auto` makes the other compute to `auto` too, which would give
      the track a scroller of its own and take the scrolling off the page again.
      It also clips the off-screen pane when it is the taller of the two.

      `items-start` stops the panes stretching to the track, so each keeps its own
      content height and can be measured; the height below is then the active
      pane's. Without it the two would size to each other and the measurement
      would just read back whatever it last wrote.

      `-mx-4` hands the shell's page margin to the panes: the track spans the full
      width, so each pane does too, and each lays that margin back inside itself.
      Mid-swipe the two margins meet and read as the same gutter a `gap` used to
      draw, and — the point of the exercise — a pane's own scroller can now reach
      the window edge, where its scrollbar belongs. Reaching from inside a pane
      instead would put the bar past the scrollport, which simply hides it.

      Desktop: the panes collapse to `contents` and the track is the same
      single-cell grid as before, where `grid-rows-1` is minmax(0, 1fr) so the
      active view gets exactly the available height rather than being sized by its
      own content.
    -->
    <div ref="track"
         data-scroll-align-boundary
         :style="trackHeight ? { height: `${trackHeight}px` } : undefined"
         class="no-scrollbar max-sm:-mx-4 max-sm:flex max-sm:snap-x max-sm:snap-mandatory max-sm:items-start max-sm:overflow-x-auto max-sm:overflow-y-hidden max-sm:overscroll-x-contain max-sm:transition-[height] max-sm:duration-300 sm:grid sm:min-h-full sm:flex-1 sm:grid-cols-1 sm:grid-rows-1">
      <div ref="calendarPane"
           class="max-sm:grid max-sm:w-full max-sm:shrink-0 max-sm:snap-center max-sm:grid-cols-1 sm:contents">
        <ShiftCalendarView v-if="isViewRendered('calendar')"
                           v-model:date="date"
                           v-model:expanded-panel="expandedAccordionPanelIndex"
                           :show-switch-button="showSwitchButton"
                           :is-hint-open="isHintOpen"
                           :shift-markers="shiftMarkers"
                           :locations="locations"
                           :is-loading="isLoading"
                           :is-ready="hasLoaded"
                           :is-shift-data-resolved="isShiftDataResolved"
                           :max-reservation-date="maxReservationDate"
                           :free-shifts="freeShifts"
                           :marker-dates="serverDates"
                           :is-restricted="isRestricted"
                           :user="user"
                           :user-shift-locations="userShiftLocations"
                           @switch-view="shiftView = 'list'"
                           @toggle-reservation="requestToggleReservation">
          <!--
            Handed to the pane on screen rather than to both, so there is one
            link and one dialog in the document however many views are built.
            Only where there is a carousel: on desktop the button is the only
            way across, so there is nothing to offer to swipe instead. And only
            until the user answers — the notice is an offer, not a fixture.
          -->
          <template v-if="isNoticeOffered && shiftView === 'calendar'" #switch-hint>
            <ViewSwitchHint v-model:open="isHintOpen" @choose="onHintChoice" />
          </template>
        </ShiftCalendarView>
      </div>

      <div ref="listPane"
           class="max-sm:grid max-sm:w-full max-sm:shrink-0 max-sm:snap-center max-sm:grid-cols-1 sm:contents">
        <ShiftTimelineView v-if="isViewRendered('list')"
                           v-model="selectedShift"
                           :is-active="shiftView === 'list'"
                           :show-switch-button="showSwitchButton"
                           :is-hint-open="isHintOpen"
                           :locations="locations"
                           :marker-dates="serverDates"
                           :is-restricted="isRestricted"
                           :is-not-mobile="isNotMobile"
                           :is-shift-data-resolved="isShiftDataResolved"
                           :date="date"
                           :user="user"
                           :user-shift-locations="userShiftLocations"
                           @switch-view="shiftView = 'calendar'"
                           @toggle-reservation="requestToggleReservation">
          <template v-if="isNoticeOffered && shiftView === 'list'" #switch-hint>
            <ViewSwitchHint v-model:open="isHintOpen" @choose="onHintChoice" />
          </template>
        </ShiftTimelineView>
      </div>
    </div>

    <!--
      Marks the bottom of the window while the view on screen runs past it, so the
      page reads as continuing rather than ending. Runs on behind the indicator to the
      bottom of the window: stopping on top of it draws a line across the page where
      the two meet. It fades itself out over the last 4rem of the scroll — at the
      end of the page there is nothing left to point at. A view short enough to
      fit never shows it. Only where the page is the scroller.
    -->
    <div aria-hidden="true"
         class="page-end-fade bottom-0 h-[calc(env(safe-area-inset-bottom)+6rem)] sm:hidden" />

    <!--
      Says which of the two views you are on, and that there is exactly one
      other to reach. The dot is small but its button is a full tap target.

      `fixed` rather than `sticky`: the indicator has to sit at the bottom of the
      window whatever the views are doing. A volunteer rostered onto nothing gets
      a short timeline, and `sticky` would let the dots ride up to the end of
      that content — they are how you leave the view, so they cannot go
      wandering with it. The page is padded out from under them below.

      The safe-area padding matters here: pinned to the bottom of the window,
      without it these sit under the home indicator on a notched phone.
    -->
    <nav class="soft-blur-bar flex items-center justify-center py-1 max-sm:fixed max-sm:inset-x-0 max-sm:bottom-0 max-sm:z-30 pb-[calc(env(safe-area-inset-bottom)+0.25rem)] sm:hidden"
         aria-label="Dashboard views">
      <button v-for="view in VIEWS"
              :key="view"
              type="button"
              class="flex size-6 cursor-pointer items-center justify-center"
              :aria-label="`Show the ${VIEW_LABELS[view]}`"
              :aria-current="view === shiftView ? 'true' : 'false'"
              @click="shiftView = view">
        <!-- The inactive dot still has to read as a place you can go, so it is
          only a step down in weight from the active one, not a hint of one. -->
        <span class="size-2 rounded-full transition-colors"
              :class="view === shiftView
                ? 'bg-neutral-600 dark:bg-neutral-200'
                : 'bg-neutral-400 dark:bg-neutral-500'" />
      </button>
    </nav>
  </div>
  <!--
    The app's own dialog rather than PrimeVue's. The shift detail sheet behind
    this one is a native <dialog> opened with `showModal()`, which puts it in
    the top layer — and nothing outside the top layer paints over that, at any
    z-index. So a PrimeVue overlay asking to remove a reservation came up
    *under* the sheet that asked for it. Two modal dialogs stack in the order
    they were opened, which puts this one where it belongs.
  -->
  <Dialog v-model:visible="showRemoveReservationModal" class="w-[calc(100vw-2rem)] max-w-lg">
    <template #header>
      <h3 class="text-xl font-semibold">Confirmation</h3>
    </template>

    <p>{{ shiftRemoveConfirmMessage }}</p>

    <template #footer>
      <PButton label="Cancel" severity="secondary" outlined @click="cancelRemoveReservation" />
      <PButton label="Remove Reservation" @click="confirmRemoveReservation" />
    </template>
  </Dialog>
</template>
