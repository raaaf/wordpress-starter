/**
 * Video lightbox for links to video files (e.g. a "Video ansehen" button).
 *
 * Progressive enhancement: without JS the link opens the file as before.
 * With JS a click plays the video in the native `<dialog>` from
 * `templates/partials/video-dialog.blade.php`; `<dialog>` brings focus trap
 * and Esc. Closing stops playback and drops the source so the download ends.
 */

const VIDEO_PATH = /\.(mp4|webm|m4v|mov)$/i;
const EXIT_MS = 200;

export function isVideoLink(anchor: HTMLAnchorElement): boolean {
  let url: URL;
  try {
    url = new URL(anchor.href, location.href);
  } catch {
    return false;
  }

  return (url.protocol === 'http:' || url.protocol === 'https:') && VIDEO_PATH.test(url.pathname);
}

export function initVideoLightbox(root: Document = document): void {
  const dialog = root.querySelector<HTMLDialogElement>('dialog[data-video-dialog]');
  const video = dialog?.querySelector<HTMLVideoElement>('video');
  if (!dialog || !video || typeof dialog.showModal !== 'function') {
    return;
  }

  // Links open in the dialog, not a new tab: drop the new-tab hints rendered for no-JS.
  root.querySelectorAll<HTMLAnchorElement>('a[href]').forEach((anchor) => {
    if (!isVideoLink(anchor)) {
      return;
    }
    anchor.removeAttribute('target');
    anchor.querySelector('[data-new-tab-hint]')?.remove();
    const label = anchor.getAttribute('data-new-tab-hint-label');
    if (label !== null) {
      anchor.setAttribute('aria-label', label);
      anchor.removeAttribute('data-new-tab-hint-label');
    }
  });

  let opener: HTMLAnchorElement | null = null;

  root.addEventListener(
    'click',
    (event) => {
      if (event.defaultPrevented || event.button !== 0) {
        return;
      }
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
        return;
      }

      const anchor = (event.target as HTMLElement | null)?.closest<HTMLAnchorElement>('a[href]');
      if (!anchor || !isVideoLink(anchor)) {
        return;
      }

      event.preventDefault();
      opener = anchor;
      dialog.setAttribute('aria-label', anchor.textContent?.trim() || 'Video');
      video.src = anchor.href;
      dialog.showModal();
      video.play()?.catch(() => {
        // Autoplay can be refused; the controls stay usable.
      });
    },
    true
  );

  dialog.addEventListener('click', (event) => {
    // A click on the backdrop targets the dialog itself, not its content.
    if (event.target === dialog) {
      dialog.close();
    }
  });

  dialog.addEventListener('close', () => {
    video.pause();
    opener?.focus();
    opener = null;
    // Drop the source after the 180ms exit fade (app.css .video-dialog), so the
    // frame does not go black while it fades; skip it if reopened meanwhile.
    window.setTimeout(() => {
      if (!dialog.open) {
        video.removeAttribute('src');
        video.load();
      }
    }, EXIT_MS);
  });
}
