use app::models::User;
use laravel::db::{self, values};
use laravel::model::create;
use laravel::testing::prelude::*;

#[laravel::test]
async fn users_log_in_with_their_lowercased_email(app: Application) -> laravel::Result<()> {
    let user = create!(User::factory() { email: "ada@example.com", password: "secret-pass" }).await?;

    app.post("/api/v1/auth/login")
        .json(json!({ "email": "Ada@Example.com", "password": "secret-pass" }))
        .await
        .assert_ok()
        .assert_exact_json(json!({ "two_factor": false }))
        .assert_authenticated_as(&user);

    Ok(())
}

#[laravel::test]
async fn existing_php_bcrypt_hashes_are_accepted(app: Application) -> laravel::Result<()> {
    // A `$2y$` hash made by PHP's password_hash("contract-pass")...
    db::table("users")
        .insert(values! {
            name: "From PHP",
            email: "php@example.com",
            password: "$2y$10$e3huhRNjQWuEmBF.45PhDOvpcNTFJ7bnP4yrsxcWrDSdxq1ZjvT9a",
        })
        .await?;

    app.post("/api/v1/auth/login")
        .json(json!({ "email": "php@example.com", "password": "contract-pass" }))
        .await
        .assert_ok()
        .assert_authenticated();

    Ok(())
}

#[laravel::test]
async fn wrong_credentials_fail_on_the_email_field(app: Application) -> laravel::Result<()> {
    create!(User::factory() { email: "ada@example.com", password: "secret-pass" }).await?;

    app.post("/api/v1/auth/login")
        .json(json!({ "email": "ada@example.com", "password": "nope" }))
        .await
        .assert_unprocessable()
        .assert_exact_json(json!({
            "message": "These credentials do not match our records.",
            "errors": { "email": ["These credentials do not match our records."] },
        }))
        .assert_guest();

    Ok(())
}

#[laravel::test]
async fn login_requires_email_and_password(app: Application) {
    app.post("/api/v1/auth/login")
        .json(json!({}))
        .await
        .assert_unprocessable()
        .assert_json_path("message", "The email field is required. (and 1 more error)")
        .assert_json_path("errors.password.0", "The password field is required.");
}

#[laravel::test]
async fn me_returns_the_user_resource(app: Application) -> laravel::Result<()> {
    let user = create!(User::factory() { name: "Ada", email: "ada@example.com" }).await?;

    app.get("/api/v1/me")
        .header("accept", "application/json")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_exact_json(json!({
            "data": {
                "id": user.id,
                "name": "Ada",
                "email": "ada@example.com",
                "timezone": "UTC",
                "desired_retention": 0.9,
                "daily_new_limit": 20,
                "daily_review_limit": 200,
                "ai_use_notes_context": true,
                "settings": {},
                "created_at": app::support::iso(user.created_at.expect("set on create")),
            },
        }));

    Ok(())
}

#[laravel::test]
async fn guests_get_401_json(app: Application) {
    app.get("/api/v1/me")
        .header("accept", "application/json")
        .await
        .assert_unauthorized()
        .assert_exact_json(json!({ "message": "Unauthenticated." }));
}

#[laravel::test]
async fn logout_ends_the_session(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    app.post("/api/v1/auth/logout")
        .json(json!({}))
        .acting_as(&user)
        .await
        .assert_no_content()
        .assert_guest();

    Ok(())
}
