{{--
    Video lightbox. resources/js/video-lightbox.ts opens it for links to video
    files (.mp4, .webm, .m4v, .mov) and sets the source; without JS the markup
    stays inert and the links open the file as before.
--}}
<dialog data-video-dialog aria-label="{{ __('Video', 'wp-starter') }}"
        class="video-dialog m-auto w-[calc(100%-32px)] max-w-[1100px] overflow-visible border-0 bg-transparent p-0">
    <form method="dialog" class="mb-2 flex justify-end">
        <button type="submit" class="video-dialog__close inline-flex items-center justify-center size-11 rounded-full bg-surface text-content cursor-pointer focus-visible:outline-3 focus-visible:outline-offset-2 focus-visible:outline-[var(--ring-focus)]" aria-label="{{ __('Video schließen', 'wp-starter') }}">
            <x-icon name="close" class="w-6 h-6" aria-hidden="true" />
        </button>
    </form>
    <video controls playsinline preload="none" class="block w-full aspect-video bg-surface-inverse"></video>
</dialog>
