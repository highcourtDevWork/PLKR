use laravel::auth::{Authenticate, RedirectIfAuthenticated};
use laravel::prelude::*;

use crate::http::handlers::{csrf_cookie, learning_paths, me, sessions};

pub fn routes(route: &mut Router) {
    route.get("/sanctum/csrf-cookie", csrf_cookie::show);

    route.prefix("/api/v1").group(|route| {
        // Fortify's `guest` middleware: a logged-in user posting the login form is redirected...
        route
            .post("/auth/login", sessions::store)
            .middleware(RedirectIfAuthenticated);

        route.middleware(Authenticate).group(|route| {
            route.post("/auth/logout", sessions::destroy);

            route.get("/me", me::show);

            route.get("/learning-paths", learning_paths::index);
            route.get("/learning-paths/{learning_path}", learning_paths::show);
        });

        // PHP's 404 for an unknown API route...
        route.fallback(async |request: Request| {
            laravel::abort_with(
                404,
                format!(
                    "The route {} could not be found.",
                    request.path().trim_start_matches('/')
                ),
            )
        });
    });
}
