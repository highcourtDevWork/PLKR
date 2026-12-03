use std::collections::HashMap;

use laravel::db::{self, Order, col};
use laravel::prelude::*;
use serde_json::{Value, json};

use crate::models::User;
use crate::models::learning_path::{self, LearningPathRow, ModuleRow, ProgressRow, TopicRow};
use crate::support::resource_collection;

const FILTERS: [&str; 2] = ["title", "is_system"];
const SORTS: [&str; 4] = ["position", "title", "created_at", "updated_at"];

/// `GET /api/v1/learning-paths`: own and system paths with module, topic and completed-topic counts.
pub async fn index(Authenticated(user): Authenticated<User>, request: Request) -> laravel::Result<Json<Value>> {
    let params = ListParams::parse(request.uri().query().unwrap_or_default())?;

    let query = learning_path::visible_to(&user)
        .add_select([
            db::raw!("(select count(*) from modules where modules.learning_path_id = learning_paths.id and modules.deleted_at is null)").alias("modules_count"),
            db::raw!("(select count(*) from topics inner join modules on modules.id = topics.module_id where modules.learning_path_id = learning_paths.id and topics.deleted_at is null and modules.deleted_at is null)").alias("topics_count"),
            completed_topics_count(user.id).alias("completed_topics_count"),
        ])
        .when_some(params.title.clone(), |query, title| query.filter(col("title").contains(title.to_lowercase())))
        .when_some(params.is_system, |query, is_system| {
            query.filter(if is_system { col("user_id").is_null() } else { col("user_id").eq(user.id) })
        });

    let paths = params
        .sorts
        .iter()
        .fold(query, |query, sort| query.order_by(sort.clone()))
        .order_by("id")
        .paginate::<LearningPathRow>(params.per_page)
        .await?
        .with_query_string()
        .map(|path| path.to_list_item(&user));

    Ok(Json(resource_collection(serde_json::to_value(paths)?)))
}

/// `GET /api/v1/learning-paths/{id}`: the module → topic → subtopic tree with the user's progress, in 4 queries.
pub async fn show(
    Authenticated(user): Authenticated<User>,
    Params(id): Params<String>,
) -> laravel::Result<Json<Value>> {
    let path: Option<LearningPathRow> = learning_path::query()
        .add_select([
            db::raw!("null").alias("modules_count"),
            db::raw!("null").alias("topics_count"),
            db::raw!("null").alias("completed_topics_count"),
        ])
        .filter(col("id").eq(id.as_str()))
        .first()
        .await?;

    // Same 404 bodies as PHP: route model binding names the model, the policy's denyAsNotFound doesn't...
    let Some(path) = path else {
        laravel::abort!(404, "No query results for model [App\\Models\\LearningPath] {id}");
    };
    if !path.is_visible_to(&user) {
        laravel::abort!(404);
    }

    let modules: Vec<ModuleRow> = db::table("modules")
        .filter(col("learning_path_id").eq(path.id) & col("deleted_at").is_null())
        .order_by("position")
        .order_by("id")
        .get()
        .await?;

    let module_ids: Vec<u64> = modules.iter().map(|module| module.id).collect();
    let topics: Vec<TopicRow> = if module_ids.is_empty() {
        Vec::new()
    } else {
        db::table("topics")
            .filter(col("module_id").is_in(module_ids) & col("deleted_at").is_null())
            .order_by("position")
            .order_by("id")
            .get()
            .await?
    };

    let topic_ids: Vec<u64> = topics.iter().map(|topic| topic.id).collect();
    let progress: HashMap<u64, ProgressRow> = if topic_ids.is_empty() {
        HashMap::new()
    } else {
        db::table("user_topic_progress")
            .filter(col("user_id").eq(user.id) & col("topic_id").is_in(topic_ids))
            .get::<ProgressRow>()
            .await?
            .into_iter()
            .map(|row| (row.topic_id, row))
            .collect()
    };

    let modules: Vec<Value> = modules
        .iter()
        .map(|module| module.to_tree(&topics, &progress))
        .collect();

    let mut data = path.to_resource(&user);
    data["modules"] = json!(modules);

    Ok(Json(json!({ "data": data })))
}

fn completed_topics_count(user_id: u64) -> db::Raw {
    db::raw!(
        "(select count(*) from topics inner join modules on modules.id = topics.module_id where modules.learning_path_id = learning_paths.id and topics.deleted_at is null and modules.deleted_at is null and exists (select 1 from user_topic_progress where user_topic_progress.topic_id = topics.id and user_topic_progress.user_id = {user_id} and user_topic_progress.status = 'completed'))"
    )
}

/// The spatie/laravel-query-builder parameters the PHP endpoint accepts; anything else is a 400.
struct ListParams {
    title: Option<String>,
    is_system: Option<bool>,
    sorts: Vec<Order>,
    per_page: u64,
}

impl ListParams {
    fn parse(query: &str) -> laravel::Result<Self> {
        let pairs: Vec<(String, String)> = form_urlencoded::parse(query.as_bytes()).into_owned().collect();
        let value = |key: &str| {
            pairs
                .iter()
                .find(|(name, _)| name == key)
                .map(|(_, value)| value.clone())
        };

        let filters: Vec<(String, String)> = pairs
            .iter()
            .filter_map(|(key, value)| {
                let name = key.strip_prefix("filter[")?.strip_suffix(']')?;
                Some((name.to_owned(), value.clone()))
            })
            .collect();

        let unknown: Vec<&str> = filters
            .iter()
            .map(|(name, _)| name.as_str())
            .filter(|name| !FILTERS.contains(name))
            .collect();
        if !unknown.is_empty() {
            laravel::abort!(
                400,
                "Requested filter(s) `{}` are not allowed. Allowed filter(s) are `{}`.",
                unknown.join(", "),
                FILTERS.join(", ")
            );
        }

        let filter = |name: &str| {
            filters
                .iter()
                .find(|(key, _)| key == name)
                .map(|(_, value)| value.clone())
                .filter(|value| !value.is_empty())
        };

        Ok(Self {
            title: filter("title"),
            is_system: filter("is_system").map(|value| is_truthy(&value)),
            sorts: parse_sorts(value("sort").as_deref())?,
            per_page: value("per_page").map_or(20, |value| php_int(&value)).clamp(1, 100) as u64,
        })
    }
}

fn parse_sorts(sort: Option<&str>) -> laravel::Result<Vec<Order>> {
    let Some(sort) = sort.filter(|sort| !sort.is_empty()) else {
        return Ok(vec![col("position").asc()]);
    };

    let fields: Vec<&str> = sort.split(',').filter(|field| !field.is_empty()).collect();
    let unknown: Vec<&str> = fields
        .iter()
        .map(|field| field.trim_start_matches('-'))
        .filter(|field| !SORTS.contains(field))
        .collect();
    if !unknown.is_empty() {
        laravel::abort!(
            400,
            "Requested sort(s) `{}` is not allowed. Allowed sort(s) are `{}`.",
            unknown.join(", "),
            SORTS.join(", ")
        );
    }

    Ok(fields
        .iter()
        .map(|field| match field.strip_prefix('-') {
            Some(field) => col(field).desc(),
            None => col(*field).asc(),
        })
        .collect())
}

/// PHP's `filter_var($value, FILTER_VALIDATE_BOOLEAN)`.
fn is_truthy(value: &str) -> bool {
    matches!(value.trim().to_lowercase().as_str(), "1" | "true" | "on" | "yes")
}

/// PHP's `(int)` cast as `$request->integer()` uses it: leading digits, otherwise 0.
fn php_int(value: &str) -> i64 {
    let value = value.trim();
    let digits: String = value
        .char_indices()
        .take_while(|(index, char)| char.is_ascii_digit() || (*index == 0 && (*char == '-' || *char == '+')))
        .map(|(_, char)| char)
        .collect();

    digits.parse().unwrap_or(0)
}
