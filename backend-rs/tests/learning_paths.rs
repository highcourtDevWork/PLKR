use app::models::User;
use laravel::db::{self, values};
use laravel::testing::prelude::*;

async fn path(user_id: Option<u64>, title: &str, position: u32) -> laravel::Result<u64> {
    db::table("learning_paths")
        .insert_get_id(
            values! { user_id: user_id, title: title, level: "beginner", position: position },
            "id",
        )
        .await
        .map(|id| id as u64)
}

async fn module(path_id: u64, position: u32) -> laravel::Result<u64> {
    db::table("modules")
        .insert_get_id(
            values! { learning_path_id: path_id, title: "Module", position: position },
            "id",
        )
        .await
        .map(|id| id as u64)
}

async fn topic(module_id: u64, parent_id: Option<u64>, position: u32) -> laravel::Result<u64> {
    db::table("topics")
        .insert_get_id(
            values! { module_id: module_id, parent_id: parent_id, title: "Topic", level: "beginner", position: position },
            "id",
        )
        .await
        .map(|id| id as u64)
}

async fn progress(user: &User, topic_id: u64, status: &str) -> laravel::Result<()> {
    db::table("user_topic_progress")
        .insert(values! { user_id: user.id, topic_id: topic_id, status: status })
        .await?;

    Ok(())
}

#[laravel::test]
async fn guests_are_rejected(app: Application) {
    app.get("/api/v1/learning-paths")
        .header("accept", "application/json")
        .await
        .assert_unauthorized();
}

#[laravel::test]
async fn it_lists_own_and_system_paths_but_not_other_users_paths(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;
    let other = User::factory().create().await?;
    let own = path(Some(user.id), "Mine", 0).await?;
    let system = path(None, "System", 1).await?;
    path(Some(other.id), "Theirs", 0).await?;

    app.get("/api/v1/learning-paths")
        .header("accept", "application/json")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_json_count_at("data", 2)
        .assert_json(json!({
            "data": [
                { "id": own, "can_edit": true, "is_system": false },
                { "id": system, "can_edit": false, "is_system": true },
            ],
            "links": { "prev": null, "next": null },
            "meta": { "current_page": 1, "per_page": 20, "total": 2 },
        }));

    Ok(())
}

#[laravel::test]
async fn it_filters_system_paths_and_counts_topics(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;
    let system = path(None, "System", 0).await?;
    let module = module(system, 0).await?;
    let done = topic(module, None, 0).await?;
    topic(module, None, 1).await?;
    topic(module, Some(done), 0).await?;
    progress(&user, done, "completed").await?;
    path(Some(user.id), "Mine", 0).await?;

    app.get("/api/v1/learning-paths?filter[is_system]=1")
        .header("accept", "application/json")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_json_count_at("data", 1)
        .assert_json(json!({
            "data": [{ "id": system, "modules_count": 1, "topics_count": 3, "completed_topics_count": 1 }],
        }));

    Ok(())
}

#[laravel::test]
async fn it_rejects_unknown_filters_and_sorts(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;

    for uri in [
        "/api/v1/learning-paths?filter[user_id]=1",
        "/api/v1/learning-paths?sort=user_id",
    ] {
        app.get(uri)
            .header("accept", "application/json")
            .acting_as(&user)
            .await
            .assert_status(400);
    }

    Ok(())
}

#[laravel::test]
async fn it_shows_the_tree_with_subtopics_and_progress(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;
    let own = path(Some(user.id), "Mine", 0).await?;
    let empty = module(own, 0).await?;
    let filled = module(own, 1).await?;
    let parent = topic(filled, None, 0).await?;
    let sibling = topic(filled, None, 1).await?;
    let child = topic(filled, Some(parent), 0).await?;
    progress(&user, parent, "in_progress").await?;

    app.get(format!("/api/v1/learning-paths/{own}"))
        .header("accept", "application/json")
        .acting_as(&user)
        .await
        .assert_ok()
        .assert_json_count_at("data.modules", 2)
        .assert_json_count_at("data.modules.0.topics", 0)
        .assert_json_count_at("data.modules.1.topics", 2)
        .assert_json(json!({
            "data": {
                "id": own,
                "can_edit": true,
                "modules": [
                    { "id": empty },
                    {
                        "id": filled,
                        "topics": [
                            { "id": parent, "progress": { "status": "in_progress" }, "subtopics": [{ "id": child, "progress": { "status": "not_started" } }] },
                            { "id": sibling, "progress": { "status": "not_started", "mastery": 0.0 }, "subtopics": [] },
                        ],
                    },
                ],
            },
        }))
        .assert_json_missing_path("data.modules_count")
        .assert_json_missing_path("data.modules.1.topics.0.subtopics.0.subtopics");

    Ok(())
}

#[laravel::test]
async fn it_hides_other_users_and_deleted_paths(app: Application) -> laravel::Result<()> {
    let user = User::factory().create().await?;
    let other = User::factory().create().await?;
    let foreign = path(Some(other.id), "Theirs", 0).await?;
    let deleted = path(Some(user.id), "Gone", 0).await?;
    db::table("learning_paths")
        .filter(db::col("id").eq(deleted))
        .update(values! { deleted_at: laravel::now().timestamp() })
        .await?;

    for id in [foreign, deleted] {
        app.get(format!("/api/v1/learning-paths/{id}"))
            .header("accept", "application/json")
            .acting_as(&user)
            .await
            .assert_not_found();
    }

    Ok(())
}
