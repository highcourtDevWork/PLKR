use laravel::auth::{Authenticatable, RememberToken};
use laravel::hash::PasswordHash;
use laravel::model::{Faker, IntoCreate, create, factory, model};
use laravel::numeric::Decimal;
use laravel::time::Timestamp;
use serde_json::{Value, json};

use crate::support::iso;

#[model]
#[derive(Authenticatable)]
pub struct User {
    pub id: u64,
    pub name: String,
    pub email: String,
    pub email_verified_at: Option<Timestamp>,
    #[serde(skip)]
    pub password: PasswordHash,
    #[serde(skip)]
    pub remember_token: Option<RememberToken>,
    #[default]
    pub timezone: String,
    #[default]
    pub desired_retention: Decimal,
    #[default]
    pub daily_new_limit: u16,
    #[default]
    pub daily_review_limit: u16,
    #[default]
    pub ai_use_notes_context: bool,
    pub settings: Option<Value>,
    pub created_at: Option<Timestamp>,
    pub updated_at: Option<Timestamp>,
}

impl User {
    /// The `UserResource` shape from the PHP API (docs/api/auth.md).
    pub fn to_resource(&self) -> Value {
        json!({
            "id": self.id,
            "name": self.name,
            "email": self.email,
            "timezone": self.timezone,
            "desired_retention": decimal_to_f64(&self.desired_retention),
            "daily_new_limit": self.daily_new_limit,
            "daily_review_limit": self.daily_review_limit,
            "ai_use_notes_context": self.ai_use_notes_context,
            "settings": self.settings.clone().filter(|settings| !settings.is_null()).unwrap_or_else(|| json!({})),
            "created_at": self.created_at.map(iso),
        })
    }
}

fn decimal_to_f64(value: &Decimal) -> f64 {
    value.to_string().parse().unwrap_or_default()
}

#[factory(User)]
pub struct UserFactory;

impl UserFactory {
    fn definition(fake: &mut Faker) -> impl IntoCreate<User> {
        create!(User {
            name: fake.name(),
            email: fake.unique().email(),
            email_verified_at: laravel::now(),
            password: "password",
        })
    }
}
