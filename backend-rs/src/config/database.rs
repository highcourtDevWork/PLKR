use laravel::config::database::{ConnectionConfig, Database};
use laravel::config::{self, Env};

#[config::section]
fn database(env: &Env) -> Database {
    let mut database = Database::from_env(env);

    // PHP writes UTC wall-clock strings into TIMESTAMP columns under MySQL's SYSTEM session time zone,
    // so reading them in UTC would shift every timestamp; match PHP's session until the data is migrated.
    // The columns hold whole seconds, so send whole seconds rather than let MySQL round up...
    database
        .add_connection(
            "mysql",
            ConnectionConfig::new("mysql://root@127.0.0.1:3306/learnos")
                .initialize("SET time_zone = 'SYSTEM'")
                .time_precision(0),
        )
        .apply_env(env);

    database
}
