# CLAUDE.md (src)

## Rate Limiting

Protect AJAX handlers with the transient-based `RateLimiter`: `RateLimiter::check($action, $max, $seconds)` returns a bool, `RateLimiter::enforce(...)` sends the 429 itself.
