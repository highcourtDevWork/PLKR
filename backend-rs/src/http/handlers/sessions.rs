use laravel::auth::Auth;
use laravel::hash::Password;
use laravel::http::NoContent;
use laravel::prelude::*;
use laravel::rate_limit::{self, Limit};
use laravel::validation::ValidRequest;
use serde_json::{Value, json};

use crate::models::User;

/// Fortify's login request: `email` and `password` are only required strings.
#[laravel::input]
#[validate(anyone)]
pub struct Login {
    #[transform(lowercase)]
    #[validate(required)]
    email: String,
    #[validate(required)]
    password: Password,
    #[serde(default)]
    remember: bool,
}

/// `POST /api/v1/auth/login`, matching Fortify: 200 `{ "two_factor": false }`, 422 on `email`, 429 after 5 attempts/min.
pub async fn store(auth: Auth<User>, login: ValidRequest<Login>) -> laravel::Result<Json<Value>> {
    let limit = Limit::per_minute(5);
    let key = format!("login:{}|{}", login.email, login.request().ip());

    // Fortify's `throttle:login` counts every attempt, successful ones included...
    rate_limit::check(&key, limit).await??;
    rate_limit::hit(&key, limit).await?;

    auth.attempt(&login.email, &login.password)
        .remember(login.remember)
        .await?;

    Ok(Json(json!({ "two_factor": false })))
}

/// `POST /api/v1/auth/logout`.
pub async fn destroy(auth: Auth<User>) -> laravel::Result<NoContent> {
    auth.logout().await?;

    Ok(NoContent)
}
