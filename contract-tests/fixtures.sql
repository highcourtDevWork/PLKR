-- Contract-test fixtures for the learnos_rs_test database. Fixed ids from 900000 so reruns are idempotent.
-- Never load this into `learnos`.
SET time_zone = 'SYSTEM';

DELETE FROM user_topic_progress WHERE user_id BETWEEN 900000 AND 900099;
DELETE FROM topics WHERE id BETWEEN 900000 AND 900999 AND parent_id IS NOT NULL;
DELETE FROM topics WHERE id BETWEEN 900000 AND 900999;
DELETE FROM modules WHERE id BETWEEN 900000 AND 900999;
DELETE FROM learning_paths WHERE id BETWEEN 900000 AND 900999;
DELETE FROM users WHERE id BETWEEN 900000 AND 900099;

-- Password for both users: contract-pass
INSERT INTO users (id, name, email, password, timezone, desired_retention, daily_new_limit, daily_review_limit, ai_use_notes_context, settings, created_at, updated_at) VALUES
  (900001, 'Ada Contract', 'ada@contract.test', '$2y$10$e3huhRNjQWuEmBF.45PhDOvpcNTFJ7bnP4yrsxcWrDSdxq1ZjvT9a', 'Asia/Kolkata', 0.85, 15, 150, 0, '{"theme":"dark"}', '2026-11-27 10:00:00', '2026-11-28 11:30:00'),
  (900002, 'Bob Contract', 'bob@contract.test', '$2y$10$e3huhRNjQWuEmBF.45PhDOvpcNTFJ7bnP4yrsxcWrDSdxq1ZjvT9a', 'UTC', 0.90, 20, 200, 1, NULL, '2026-11-27 10:00:00', '2026-11-27 10:00:00');

INSERT INTO learning_paths (id, user_id, title, description, level, color, icon, position, created_at, updated_at, deleted_at) VALUES
  (900101, 900001, 'Alpha own path', 'Mine', 'beginner', '#ff0000', 'book', 0, '2026-11-27 09:00:00', '2026-11-29 23:45:10', NULL),
  (900102, 900001, 'Zeta own path', NULL, 'advanced', NULL, NULL, 2, '2026-11-25 09:00:00', '2026-11-25 09:00:00', NULL),
  (900103, 900001, 'Deleted own path', NULL, 'beginner', NULL, NULL, 3, '2026-11-25 09:00:00', '2026-11-25 09:00:00', '2026-11-26 09:00:00'),
  (900104, NULL, 'Contract system path', 'Seeded', 'intermediate', NULL, NULL, 1, '2026-11-20 00:00:00', '2026-11-20 00:00:00', NULL),
  (900105, 900002, 'Bob private path', NULL, 'beginner', NULL, NULL, 0, '2026-11-27 09:00:00', '2026-11-27 09:00:00', NULL);

INSERT INTO modules (id, learning_path_id, title, description, level, position, created_at, updated_at, deleted_at) VALUES
  (900201, 900101, 'Empty module', NULL, NULL, 0, NOW(), NOW(), NULL),
  (900202, 900101, 'Eloquent', 'ORM', 'intermediate', 1, NOW(), NOW(), NULL),
  (900203, 900101, 'Deleted module', NULL, NULL, 2, NOW(), NOW(), '2026-11-26 09:00:00'),
  (900204, 900104, 'System module', NULL, 'beginner', 0, NOW(), NOW(), NULL);

INSERT INTO topics (id, module_id, parent_id, title, summary, level, estimated_minutes, position, created_at, updated_at, deleted_at) VALUES
  (900301, 900202, NULL, 'Relationships', 'hasMany etc.', 'beginner', 30, 0, NOW(), NOW(), NULL),
  (900302, 900202, NULL, 'Eager loading', NULL, 'intermediate', NULL, 1, NOW(), NOW(), NULL),
  (900303, 900202, 900301, 'Has many through', NULL, 'advanced', 15, 1, NOW(), NOW(), NULL),
  (900304, 900202, 900301, 'Belongs to', NULL, 'beginner', NULL, 0, NOW(), NOW(), NULL),
  (900305, 900202, NULL, 'Deleted topic', NULL, 'beginner', NULL, 2, NOW(), NOW(), '2026-11-26 09:00:00'),
  (900306, 900203, NULL, 'Topic in deleted module', NULL, 'beginner', NULL, 0, NOW(), NOW(), NULL),
  (900307, 900204, NULL, 'System topic one', NULL, 'beginner', NULL, 0, NOW(), NOW(), NULL),
  (900308, 900204, NULL, 'System topic two', NULL, 'beginner', NULL, 1, NOW(), NOW(), NULL);

INSERT INTO user_topic_progress (user_id, topic_id, status, mastery, last_studied_at, completed_at, created_at, updated_at) VALUES
  (900001, 900301, 'in_progress', 12.50, '2026-11-30 08:15:00', NULL, NOW(), NOW()),
  (900001, 900304, 'completed', 0, '2026-11-30 09:00:00', '2026-11-30 09:05:00', NOW(), NOW()),
  (900001, 900305, 'completed', 0, NULL, '2026-11-30 09:05:00', NOW(), NOW()),
  (900001, 900307, 'completed', 0, NULL, '2026-12-01 18:00:00', NOW(), NOW()),
  (900002, 900308, 'completed', 0, NULL, '2026-12-01 18:00:00', NOW(), NOW());
