use laravel::http::NoContent;

/// Sanctum's `GET /sanctum/csrf-cookie`: the `web` group's CSRF middleware sets the `XSRF-TOKEN` cookie.
pub async fn show() -> NoContent {
    NoContent
}
