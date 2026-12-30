import { onBeforeUnmount, onMounted } from "vue";
import type { Ref } from "vue";

/**
 * Returns the nearest ancestor that scrolls, or the document when none does.
 */
function scroller(element: HTMLElement): HTMLElement {
  for (let parent = element.parentElement; parent; parent = parent.parentElement) {
    if (/auto|scroll|overlay/.test(getComputedStyle(parent).overflowY)) {
      return parent;
    }
  }

  return document.documentElement;
}

/**
 * Manages canvas auto-sizing, drag-to-pan scrolling, and empty-space click selection clearing.
 */
export function useCanvasPan(
  canvas: Ref<HTMLElement | null>,
  onEmptyClick: () => void,
  onOutsideClick: (event: MouseEvent) => void,
): {
  startPan: (event: MouseEvent) => void;
  onCanvasClick: (event: MouseEvent) => void;
} {
  const fit = { height: "" };
  const pan = { active: false, moved: false, x: 0, y: 0, left: 0, top: 0 };

  /**
   * Sizes the canvas to the space left below it so nothing around it scrolls.
   */
  function fitCanvas(): void {
    const element = canvas.value;

    if (!element) {
      return;
    }

    const parent = scroller(element);

    const bottom =
      parent === document.documentElement
        ? window.innerHeight
        : parent.getBoundingClientRect().bottom;

    const space = bottom - element.getBoundingClientRect().top - 24;

    element.style.height = `${Math.max(space, 320)}px`;

    const overflow = parent.scrollHeight - parent.clientHeight;

    if (overflow > 0) {
      element.style.height = `${Math.max(space - overflow, 320)}px`;
    }

    fit.height = element.style.height;
    element.parentElement?.style.setProperty("--editor-height", element.style.height);
  }

  /**
   * Fits the canvas again on a window resize, unless the user has set its height by hand.
   */
  function refitCanvas(): void {
    if (canvas.value?.style.height === fit.height) {
      fitCanvas();
    }
  }

  /**
   * Starts panning the canvas when a drag begins on empty space.
   */
  function startPan(event: MouseEvent): void {
    if (!(event.target instanceof Element) || !canvas.value || event.button !== 0) {
      return;
    }

    const rect = canvas.value.getBoundingClientRect();

    if (
      canvas.value.clientWidth > 0 &&
      canvas.value.clientHeight > 0 &&
      (event.clientX >= rect.left + canvas.value.clientWidth ||
        event.clientY >= rect.top + canvas.value.clientHeight)
    ) {
      return;
    }

    if (!event.target.closest("button, .menu")) {
      Object.assign(pan, {
        active: true,
        moved: false,
        x: event.clientX,
        y: event.clientY,
        left: canvas.value.scrollLeft,
        top: canvas.value.scrollTop,
      });
    }
  }

  /**
   * Scrolls the canvas by how far the pointer has moved since the pan started.
   */
  function movePan(event: MouseEvent): void {
    if (pan.active && canvas.value) {
      const dx = event.clientX - pan.x;
      const dy = event.clientY - pan.y;

      pan.moved = pan.moved || Math.abs(dx) + Math.abs(dy) > 3;
      canvas.value.scrollLeft = pan.left - dx;
      canvas.value.scrollTop = pan.top - dy;
    }
  }

  /**
   * Ends the pan.
   */
  function endPan(): void {
    pan.active = false;
  }

  /**
   * Clears the selection when empty canvas is clicked, unless the click ended a pan.
   */
  function onCanvasClick(event: MouseEvent): void {
    if (event.target === event.currentTarget && !pan.moved) {
      onEmptyClick();
    }

    pan.moved = false;
  }

  onMounted(() => {
    document.addEventListener("click", onOutsideClick);
    document.addEventListener("mousemove", movePan);
    document.addEventListener("mouseup", endPan);
    window.addEventListener("blur", endPan);
    window.addEventListener("resize", refitCanvas);
    fitCanvas();
  });

  onBeforeUnmount(() => {
    document.removeEventListener("click", onOutsideClick);
    document.removeEventListener("mousemove", movePan);
    document.removeEventListener("mouseup", endPan);
    window.removeEventListener("blur", endPan);
    window.removeEventListener("resize", refitCanvas);
  });

  return { startPan, onCanvasClick };
}
