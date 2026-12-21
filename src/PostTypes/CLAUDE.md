# CLAUDE.md (src/PostTypes)

## Custom Post Types

Post types extend `AbstractPostType` and are listed in `PostTypeServiceProvider::$postTypes`; `boot()` calls their `register()`. `$genus` ('m', 'f' or 'n') drives Neuer/Neue/Neues in the labels.
