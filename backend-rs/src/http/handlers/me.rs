use laravel::prelude::*;
use serde_json::{Value, json};

use crate::models::User;

/// `GET /api/v1/me`.
pub async fn show(Authenticated(user): Authenticated<User>) -> Json<Value> {
    Json(json!({ "data": user.to_resource() }))
}
