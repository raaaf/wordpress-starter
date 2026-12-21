# CLAUDE.md (templates/flexible)

Rules for the Flexible Content templates.

## Jump menu (Sprungmenü)

`components/section.blade.php` reads the display field `show_in_jump_menu` (default on; a layout without the field counts as shown) via `JumpMenu::isHidden()` and renders `data-jump-menu="hidden"`. The `jump_menu` layout renders no section, only a floating button; `resources/js/jump-menu.ts` publishes `--jump-menu-offset` so `.section[id]` scroll margins clear the pill. One per page: layout `max` is 1 and only the first in DOM order shows a button.
