use laravel::config;
use laravel::config::cors::{Allowed, Cors};
use laravel::time::ToSpan;

// The SPA reaches the API same-origin through Vite's proxy, so CORS only matters for a direct cross-origin setup...
#[config::section]
fn cors() -> Cors {
    Cors {
        paths: vec!["api/*".to_owned(), "sanctum/csrf-cookie".to_owned()],
        methods: Allowed::Any,
        origins: Allowed::only(["http://localhost:5173"]),
        origin_patterns: Vec::new(),
        headers: Allowed::Any,
        exposed_headers: Vec::new(),
        max_age: Some(0.seconds().into()),
        credentials: true,
    }
}
