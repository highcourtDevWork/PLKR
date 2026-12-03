use laravel::time::Timestamp;

/// Formats an instant like Carbon's `toIso8601ZuluString()`: `2026-11-27T10:00:00Z`.
pub fn iso(timestamp: Timestamp) -> String {
    timestamp.strftime("%Y-%m-%dT%H:%M:%SZ").to_string()
}

/// Reshapes a serialized `Paginator` into Laravel's API Resource collection shape: `data`, `links`, `meta`.
pub fn resource_collection(page: serde_json::Value) -> serde_json::Value {
    serde_json::json!({
        "data": page["data"],
        "links": {
            "first": page["first_page_url"],
            "last": page["last_page_url"],
            "prev": page["prev_page_url"],
            "next": page["next_page_url"],
        },
        "meta": {
            "current_page": page["current_page"],
            "from": page["from"],
            "last_page": page["last_page"],
            "links": page["links"],
            "path": page["path"],
            "per_page": page["per_page"],
            "to": page["to"],
            "total": page["total"],
        },
    })
}
