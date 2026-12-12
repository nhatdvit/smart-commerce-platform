'use client';

import { useEffect } from 'react';

/**
 * Holds the page still underneath a sheet, drawer or dialog.
 *
 * `document.body.style.overflow = 'hidden'` is the usual one-liner and it is
 * not enough. The scrolling element here is `<html>`, not `<body>`: the body's
 * overflow only reaches the viewport by propagation, and iOS Safari honours
 * that for layout while still panning the page under a finger. The reader ends
 * up dragging the menu around behind the sheet they are trying to fill in.
 *
 * Taking the body out of flow at the offset it is already at leaves nothing to
 * pan, on every browser rather than most of them. The offset has to be put
 * back on release, because `position: fixed` otherwise collapses the page to
 * the top and the reader loses their place in the menu.
 */
export function useScrollLock(locked: boolean): void {
  useEffect(() => {
    if (!locked) {
      return;
    }

    const { body, documentElement: html } = document;
    const offset = window.scrollY;
    // What the scrollbar was occupying. Without it the page reflows a few
    // pixels wider the moment it leaves flow, on a desktop browser that
    // reserves a gutter for one - a visible jolt behind the dialog.
    const gutter = window.innerWidth - html.clientWidth;
    // The whole attribute, so release restores exactly what was there and
    // nested locks cannot leave a stray declaration behind.
    const previousStyle = body.getAttribute('style');

    body.style.position = 'fixed';
    body.style.top = `-${offset}px`;
    body.style.left = '0';
    body.style.right = '0';
    body.style.overflow = 'hidden';
    if (gutter > 0) {
      body.style.paddingRight = `${gutter}px`;
    }

    return () => {
      if (previousStyle === null) {
        body.removeAttribute('style');
      } else {
        body.setAttribute('style', previousStyle);
      }
      // `html { scroll-behavior: smooth }` would animate the restore, which
      // reads as the page sliding away on its own once the sheet closes.
      const previousBehavior = html.style.scrollBehavior;
      html.style.scrollBehavior = 'auto';
      window.scrollTo(0, offset);
      html.style.scrollBehavior = previousBehavior;
    };
  }, [locked]);
}
