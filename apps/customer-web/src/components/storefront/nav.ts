/**
 * The storefront's in-page destinations.
 *
 * One scrolling page, so "navigating" means scrolling to a section rather
 * than changing route - which is why the highlighted item cannot come from
 * `usePathname()` the way the admin sidebar's does. The id of each target is
 * also the DOM id it scrolls to (`#top`, `#menu`, `#rewards`).
 *
 * Declared here, rather than beside the header that draws it, because the
 * mobile bar at the bottom of the page is a second view of the same state:
 * both read the one `activeNav` StorefrontApp holds, so tapping "Thực đơn"
 * in either place highlights it in both.
 */
export type NavTarget = 'top' | 'menu' | 'rewards';
