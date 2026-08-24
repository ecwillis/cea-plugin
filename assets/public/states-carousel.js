/**
 * JS-driven prev/next arrow controls for the states carousel — the CSS
 * scroll-snap track (states-carousel.css) is natively scrollable/swipeable
 * on its own, so if this script fails to run for any reason the carousel
 * degrades to a plain scrollable list rather than breaking entirely.
 */
(function() {
  'use strict';

  function initCarousel(root) {
    var track = root.querySelector('[data-cea-carousel-track]');
    var prevButton = root.querySelector('[data-cea-carousel-prev]');
    var nextButton = root.querySelector('[data-cea-carousel-next]');

    if (!track || !prevButton || !nextButton) {
      return;
    }

    var updateQueued = false;
    // Scroll-snap plus the track's own edge padding can leave scrollLeft a
    // few px off an exact 0/max at rest (confirmed in real Chromium, not
    // just a theoretical concern — an exact "<= 1" comparison here left
    // both arrows enabled at the true start of the track). A few px of
    // tolerance is imperceptible to a user but avoids that false read.
    var EDGE_TOLERANCE = 4;

    function updateArrows() {
      var maxScroll = track.scrollWidth - track.clientWidth;
      prevButton.disabled = track.scrollLeft <= EDGE_TOLERANCE;
      nextButton.disabled = track.scrollLeft >= maxScroll - EDGE_TOLERANCE;
      updateQueued = false;
    }

    function scheduleUpdate() {
      if (!updateQueued) {
        updateQueued = true;
        window.requestAnimationFrame(updateArrows);
      }
    }

    function scrollByPage(direction) {
      // A "page" is 80% of the visible track width, not a fixed pixel
      // count, so the step scales with however many items actually fit
      // at the current viewport width.
      track.scrollBy({ left: track.clientWidth * 0.8 * direction, behavior: 'smooth' });
    }

    prevButton.addEventListener('click', function() { scrollByPage(-1); });
    nextButton.addEventListener('click', function() { scrollByPage(1); });
    track.addEventListener('scroll', scheduleUpdate, { passive: true });
    window.addEventListener('resize', scheduleUpdate);

    updateArrows();
  }

  document.addEventListener('DOMContentLoaded', function() {
    var carousels = document.querySelectorAll('[data-cea-carousel]');

    for (var i = 0; i < carousels.length; i++) {
      initCarousel(carousels[i]);
    }
  });
})();
