use std::collections::HashMap;

use laravel::db::{self, Builder, col};
use laravel::numeric::Decimal;
use laravel::time::Timestamp;
use serde_json::{Value, json};

use crate::models::User;
use crate::support::iso;

// The ORM has no soft deletes, so these read models filter `deleted_at` themselves...

/// Own paths plus system paths (`user_id` null), without soft-deleted ones.
pub fn visible_to(user: &User) -> Builder {
    query().filter(col("user_id").eq(user.id) | col("user_id").is_null())
}

/// Every path that isn't soft-deleted.
pub fn query() -> Builder {
    db::table("learning_paths")
        .select([
            "id",
            "user_id",
            "title",
            "description",
            "level",
            "color",
            "icon",
            "position",
            "created_at",
            "updated_at",
        ])
        .filter(col("deleted_at").is_null())
}

#[derive(Debug, Clone, db::FromRow)]
/// A path row. The counts are only selected by the list (`null` elsewhere), since `FromRow` needs every column...
pub struct LearningPathRow {
    pub id: u64,
    pub user_id: Option<u64>,
    pub title: String,
    pub description: Option<String>,
    pub level: String,
    pub color: Option<String>,
    pub icon: Option<String>,
    pub position: u32,
    pub created_at: Option<Timestamp>,
    pub updated_at: Option<Timestamp>,
    pub modules_count: Option<i64>,
    pub topics_count: Option<i64>,
    pub completed_topics_count: Option<i64>,
}

impl LearningPathRow {
    pub fn is_system(&self) -> bool {
        self.user_id.is_none()
    }

    pub fn is_visible_to(&self, user: &User) -> bool {
        self.is_system() || self.user_id == Some(user.id)
    }

    /// `LearningPathResource` without the tree or counts.
    pub fn to_resource(&self, user: &User) -> Value {
        json!({
            "id": self.id,
            "title": self.title,
            "description": self.description,
            "level": self.level,
            "color": self.color,
            "icon": self.icon,
            "position": self.position,
            "is_system": self.is_system(),
            "can_edit": self.user_id == Some(user.id),
            "created_at": self.created_at.map(iso),
            "updated_at": self.updated_at.map(iso),
        })
    }

    pub fn to_list_item(&self, user: &User) -> Value {
        let mut item = self.to_resource(user);
        item["modules_count"] = json!(self.modules_count.unwrap_or(0));
        item["topics_count"] = json!(self.topics_count.unwrap_or(0));
        item["completed_topics_count"] = json!(self.completed_topics_count.unwrap_or(0));

        item
    }
}

#[derive(Debug, Clone, db::FromRow)]
pub struct ModuleRow {
    pub id: u64,
    pub learning_path_id: u64,
    pub title: String,
    pub description: Option<String>,
    pub level: Option<String>,
    pub position: u32,
}

impl ModuleRow {
    /// `ModuleResource` with its top-level topics, each with its subtopics nested in memory.
    pub fn to_tree(&self, topics: &[TopicRow], progress: &HashMap<u64, ProgressRow>) -> Value {
        let own: Vec<&TopicRow> = topics.iter().filter(|topic| topic.module_id == self.id).collect();

        let tree: Vec<Value> = own
            .iter()
            .filter(|topic| topic.parent_id.is_none())
            .map(|topic| {
                let subtopics: Vec<Value> = own
                    .iter()
                    .filter(|child| child.parent_id == Some(topic.id))
                    .map(|child| child.to_resource(progress.get(&child.id)))
                    .collect();

                let mut item = topic.to_resource(progress.get(&topic.id));
                item["subtopics"] = json!(subtopics);
                item
            })
            .collect();

        json!({
            "id": self.id,
            "learning_path_id": self.learning_path_id,
            "title": self.title,
            "description": self.description,
            "level": self.level,
            "position": self.position,
            "topics": tree,
        })
    }
}

#[derive(Debug, Clone, db::FromRow)]
pub struct TopicRow {
    pub id: u64,
    pub module_id: u64,
    pub parent_id: Option<u64>,
    pub title: String,
    pub summary: Option<String>,
    pub level: String,
    pub estimated_minutes: Option<u16>,
    pub position: u32,
}

impl TopicRow {
    pub fn to_resource(&self, progress: Option<&ProgressRow>) -> Value {
        json!({
            "id": self.id,
            "module_id": self.module_id,
            "parent_id": self.parent_id,
            "title": self.title,
            "summary": self.summary,
            "level": self.level,
            "estimated_minutes": self.estimated_minutes,
            "position": self.position,
            "progress": ProgressRow::to_resource(progress),
        })
    }
}

#[derive(Debug, Clone, db::FromRow)]
pub struct ProgressRow {
    pub topic_id: u64,
    pub status: String,
    pub mastery: Decimal,
    pub last_studied_at: Option<Timestamp>,
    pub completed_at: Option<Timestamp>,
}

impl ProgressRow {
    /// A topic without a row reports `not_started`, like `TopicResource::progress`.
    pub fn to_resource(progress: Option<&Self>) -> Value {
        json!({
            "status": progress.map_or("not_started", |progress| progress.status.as_str()),
            "mastery": progress.map_or(0.0, |progress| progress.mastery.to_string().parse::<f64>().unwrap_or_default()),
            "last_studied_at": progress.and_then(|progress| progress.last_studied_at).map(iso),
            "completed_at": progress.and_then(|progress| progress.completed_at).map(iso),
        })
    }
}
