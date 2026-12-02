import { describe, it, expect, vi } from 'vitest';
import { initVideoLightbox, isVideoLink } from './video-lightbox';

function link(href: string, doc: Document = document): HTMLAnchorElement {
  const a = doc.createElement('a');
  a.href = href;
  return a;
}

/** Own Document per test: the delegated listener sits on the root document. */
function setup(): { doc: Document; dialog: HTMLDialogElement; video: HTMLVideoElement } {
  const doc = document.implementation.createHTMLDocument();
  const dialog = doc.createElement('dialog');
  dialog.setAttribute('data-video-dialog', '');
  const video = doc.createElement('video');
  video.play = vi.fn(() => Promise.resolve());
  video.pause = vi.fn();
  video.load = vi.fn();
  dialog.append(video);
  dialog.showModal = vi.fn(() => dialog.setAttribute('open', ''));
  dialog.close = vi.fn(() => {
    dialog.removeAttribute('open');
    dialog.dispatchEvent(new Event('close'));
  });
  doc.body.append(dialog);
  return { doc, dialog, video };
}

describe('video-lightbox', () => {
  it('treats links to video files as video links, query string included', () => {
    expect(isVideoLink(link('https://example.com/film.mp4?x=1'))).toBe(true);
  });

  it('leaves other files and pages alone', () => {
    expect(isVideoLink(link('https://example.com/broschuere.pdf'))).toBe(false);
    expect(isVideoLink(link('https://example.com/mp4-ratgeber/'))).toBe(false);
  });

  it('plays the linked video in the dialog instead of navigating', () => {
    const { doc, dialog, video } = setup();
    const a = link('https://example.com/film.mp4', doc);
    a.textContent = 'Video ansehen';
    doc.body.append(a);
    initVideoLightbox(doc);

    const event = new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 });
    a.dispatchEvent(event);

    expect(event.defaultPrevented).toBe(true);
    expect(dialog.hasAttribute('open')).toBe(true);
    expect(video.getAttribute('src')).toBe('https://example.com/film.mp4');
    expect(dialog.getAttribute('aria-label')).toBe('Video ansehen');
  });

  it('stops playback and drops the source on close', () => {
    vi.useFakeTimers();
    const { doc, dialog, video } = setup();
    const a = link('https://example.com/film.mp4', doc);
    doc.body.append(a);
    initVideoLightbox(doc);
    a.dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, button: 0 }));

    dialog.close();

    expect(video.pause).toHaveBeenCalled();
    expect(video.hasAttribute('src')).toBe(true);
    vi.advanceTimersByTime(200);
    expect(video.hasAttribute('src')).toBe(false);
    vi.useRealTimers();
  });

  it('drops the new-tab hint and target of video links once the dialog is active', () => {
    const { doc } = setup();
    const a = link('https://example.com/film.mp4', doc);
    a.target = '_blank';
    a.innerHTML =
      'Video ansehen<span class="sr-only" data-new-tab-hint> (öffnet in neuem Tab)</span>';
    doc.body.append(a);
    initVideoLightbox(doc);

    expect(a.hasAttribute('target')).toBe(false);
    expect(a.querySelector('[data-new-tab-hint]')).toBeNull();
    expect(a.textContent).toBe('Video ansehen');
  });

  it('replaces an aria-label that carries the new-tab hint', () => {
    const { doc } = setup();
    const a = link('https://example.com/film.mp4', doc);
    a.setAttribute('aria-label', 'Video ansehen (öffnet in neuem Tab)');
    a.setAttribute('data-new-tab-hint-label', 'Video ansehen');
    doc.body.append(a);
    initVideoLightbox(doc);

    expect(a.getAttribute('aria-label')).toBe('Video ansehen');
  });
});
