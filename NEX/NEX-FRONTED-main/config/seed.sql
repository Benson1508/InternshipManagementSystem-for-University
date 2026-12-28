USE nex_db;

INSERT IGNORE INTO users (id, handle, display_name, email, password_hash, location, avatar_initials, balance_minor, followers)
VALUES
(1, '@maya.moves', 'Maya Moves', 'maya@nex.local', '$2y$10$abcdefghijklmnopqrstuuXz3B4iJrXlR8n0qS9Wm4b8uJcVqKc1n6', 'Nairobi, Kenya', 'MM', 28450, 24800),
(2, '@nova.rae', 'Nova Rae', 'nova@nex.local', '$2y$10$abcdefghijklmnopqrstuuXz3B4iJrXlR8n0qS9Wm4b8uJcVqKc1n6', 'Lagos, Nigeria', 'NR', 50000, 31000),
(3, '@amara.king', 'Amara King', 'amara@nex.local', '$2y$10$abcdefghijklmnopqrstuuXz3B4iJrXlR8n0qS9Wm4b8uJcVqKc1n6', 'Accra, Ghana', 'AK', 18000, 19000),
(4, '@jay.lumen', 'Jay Lumen', 'jay@nex.local', '$2y$10$abcdefghijklmnopqrstuuXz3B4iJrXlR8n0qS9Wm4b8uJcVqKc1n6', 'Kampala, Uganda', 'JL', 22000, 16000);

INSERT IGNORE INTO competitions (id, name, category, status, prize_pool_minor, voting_ends_at)
VALUES
(1, 'The Arena', 'Dance', 'LIVE', 250000, DATE_ADD(NOW(), INTERVAL 72 MINUTE)),
(2, 'Spotlight', 'General talent', 'LIVE', 150000, DATE_ADD(NOW(), INTERVAL 3 DAY)),
(3, 'Open Mic', 'Music', 'UPCOMING', 100000, DATE_ADD(NOW(), INTERVAL 7 DAY));

INSERT IGNORE INTO entries (id, user_id, competition_id, caption, vote_count, rank_position)
VALUES
(1, 2, 1, 'Own the stage', 21100, 1),
(2, 1, 1, 'Dance is my language', 18400, 2),
(3, 3, 1, 'Movement has no limits', 15700, 3),
(4, 4, 1, 'New sound, new energy', 13200, 4);

INSERT IGNORE INTO wallet_transactions (user_id, type, amount_minor, description)
VALUES
(1, 'PRIZE', 12500, 'Competition prize - The Arena'),
(1, 'ENTRY', -100, 'Competition entry - Spotlight'),
(1, 'TOPUP', 5000, 'Wallet top up');
