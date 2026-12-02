/** Smooth in-page navigation, as the delivered design's `data-jump` buttons did. */
export function scrollToSection(id: string): void {
  document.getElementById(id)?.scrollIntoView({ behavior: 'smooth' });
}

/**
 * Brings the start of `id` into view, only if it has already been scrolled
 * past. Never moves a page whose section start is still on screen.
 */
export function revealStart(id: string): void {
  const element = document.getElementById(id);
  if (element === null) {
    return;
  }
  // The same offset scrollIntoView honours: header plus the stuck category bar.
  const offset = Number.parseFloat(getComputedStyle(element).scrollMarginTop) || 0;
  if (element.getBoundingClientRect().top < offset - 1) {
    element.scrollIntoView({ behavior: 'smooth' });
  }
}

export function scrollToTop(): void {
  window.scrollTo({ top: 0, behavior: 'smooth' });
}
