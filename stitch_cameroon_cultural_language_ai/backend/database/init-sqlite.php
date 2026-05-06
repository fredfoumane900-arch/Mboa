<?php
/**
 * SQLite Database Initializer for Mboa
 *
 * Creates the schema and seeds initial data when the SQLite database file
 * does not yet exist. The function is idempotent — every CREATE TABLE uses
 * IF NOT EXISTS and every INSERT is guarded by a prior SELECT, so it is safe
 * to call multiple times.
 *
 * Syntax differences handled vs. the MySQL schema:
 *   - INT AUTO_INCREMENT PRIMARY KEY  → INTEGER PRIMARY KEY AUTOINCREMENT
 *   - TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP → DATETIME DEFAULT CURRENT_TIMESTAMP
 *   - TIMESTAMP DEFAULT CURRENT_TIMESTAMP → DATETIME DEFAULT CURRENT_TIMESTAMP
 *   - UNIQUE KEY name (cols)          → UNIQUE (cols)
 *   - BOOLEAN                         → INTEGER  (SQLite stores 0/1)
 *   - No FOREIGN KEY inline syntax issues — SQLite parses them but only
 *     enforces them when PRAGMA foreign_keys=ON (set in connectSQLite()).
 */

function initSQLiteDatabase(PDO $pdo): void
{
    // ------------------------------------------------------------------ //
    //  Schema                                                              //
    // ------------------------------------------------------------------ //

    $pdo->exec('BEGIN');

    // users
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            email         VARCHAR(255) UNIQUE NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            first_name    VARCHAR(100) NOT NULL,
            last_name     VARCHAR(100) NOT NULL,
            avatar_url    VARCHAR(500),
            level         VARCHAR(50)  DEFAULT 'Beginner',
            created_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
            updated_at    DATETIME     DEFAULT CURRENT_TIMESTAMP,
            last_login    DATETIME,
            is_active     INTEGER      DEFAULT 1
        )
    ");

    // languages
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS languages (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            name        VARCHAR(100) NOT NULL,
            code        VARCHAR(10)  UNIQUE NOT NULL,
            region      VARCHAR(100),
            description TEXT,
            is_active   INTEGER  DEFAULT 1,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP
        )
    ");

    // user_language_progress
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_language_progress (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id           INT NOT NULL,
            language_id       INT NOT NULL,
            proficiency_level VARCHAR(50) DEFAULT 'Beginner',
            xp_points         INT     DEFAULT 0,
            lessons_completed INT     DEFAULT 0,
            streak_days       INT     DEFAULT 0,
            last_practiced_at DATETIME,
            created_at        DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at        DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id)     REFERENCES users(id)     ON DELETE CASCADE,
            FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE,
            UNIQUE (user_id, language_id)
        )
    ");

    // courses
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS courses (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            language_id      INT NOT NULL,
            title            VARCHAR(255) NOT NULL,
            description      TEXT,
            difficulty_level VARCHAR(50) DEFAULT 'Beginner',
            total_lessons    INT     DEFAULT 0,
            image_url        VARCHAR(500),
            is_active        INTEGER DEFAULT 1,
            created_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE
        )
    ");

    // lessons
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lessons (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            course_id    INT NOT NULL,
            title        VARCHAR(255) NOT NULL,
            description  TEXT,
            lesson_order INT NOT NULL,
            content      TEXT,
            audio_url    VARCHAR(500),
            video_url    VARCHAR(500),
            is_active    INTEGER DEFAULT 1,
            created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
        )
    ");

    // lesson_progress
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS lesson_progress (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id      INT NOT NULL,
            lesson_id    INT NOT NULL,
            is_completed INTEGER DEFAULT 0,
            score        INT,
            completed_at DATETIME,
            attempts     INT DEFAULT 0,
            FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
            FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE,
            UNIQUE (user_id, lesson_id)
        )
    ");

    // vocabulary
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS vocabulary (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            language_id      INT NOT NULL,
            word             VARCHAR(255) NOT NULL,
            translation      VARCHAR(255) NOT NULL,
            phonetic         VARCHAR(255),
            example_sentence TEXT,
            audio_url        VARCHAR(500),
            category         VARCHAR(100),
            difficulty_level VARCHAR(50) DEFAULT 'Beginner',
            created_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE
        )
    ");

    // user_vocabulary
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_vocabulary (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id        INT NOT NULL,
            vocabulary_id  INT NOT NULL,
            mastery_level  INT DEFAULT 0,
            last_reviewed_at DATETIME,
            next_review_at   DATETIME,
            FOREIGN KEY (user_id)       REFERENCES users(id)      ON DELETE CASCADE,
            FOREIGN KEY (vocabulary_id) REFERENCES vocabulary(id) ON DELETE CASCADE,
            UNIQUE (user_id, vocabulary_id)
        )
    ");

    // channels
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS channels (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            name        VARCHAR(255) NOT NULL,
            language_id INT,
            description TEXT,
            is_public   INTEGER DEFAULT 1,
            created_by  INT,
            created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE SET NULL,
            FOREIGN KEY (created_by)  REFERENCES users(id)     ON DELETE SET NULL
        )
    ");

    // messages
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS messages (
            id             INTEGER PRIMARY KEY AUTOINCREMENT,
            channel_id     INT NOT NULL,
            user_id        INT NOT NULL,
            content        TEXT NOT NULL,
            message_type   VARCHAR(50) DEFAULT 'text',
            attachment_url VARCHAR(500),
            created_at     DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (channel_id) REFERENCES channels(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
        )
    ");

    // channel_members
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS channel_members (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            channel_id INT NOT NULL,
            user_id    INT NOT NULL,
            role       VARCHAR(50) DEFAULT 'member',
            joined_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (channel_id) REFERENCES channels(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
            UNIQUE (channel_id, user_id)
        )
    ");

    // ai_tutor_sessions
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ai_tutor_sessions (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id      INT NOT NULL,
            language_id  INT NOT NULL,
            session_type VARCHAR(50) DEFAULT 'conversation',
            started_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
            ended_at     DATETIME,
            FOREIGN KEY (user_id)     REFERENCES users(id)     ON DELETE CASCADE,
            FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE
        )
    ");

    // ai_tutor_messages
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ai_tutor_messages (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id INT NOT NULL,
            sender     VARCHAR(50) NOT NULL,
            content    TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (session_id) REFERENCES ai_tutor_sessions(id) ON DELETE CASCADE
        )
    ");

    // live_practice_sessions
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS live_practice_sessions (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            host_user_id     INT NOT NULL,
            language_id      INT NOT NULL,
            title            VARCHAR(255) NOT NULL,
            description      TEXT,
            max_participants INT DEFAULT 10,
            scheduled_at     DATETIME,
            started_at       DATETIME,
            ended_at         DATETIME,
            status           VARCHAR(50) DEFAULT 'scheduled',
            FOREIGN KEY (host_user_id) REFERENCES users(id)     ON DELETE CASCADE,
            FOREIGN KEY (language_id)  REFERENCES languages(id) ON DELETE CASCADE
        )
    ");

    // live_practice_participants
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS live_practice_participants (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id INT NOT NULL,
            user_id    INT NOT NULL,
            joined_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
            left_at    DATETIME,
            FOREIGN KEY (session_id) REFERENCES live_practice_sessions(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id)    REFERENCES users(id)                  ON DELETE CASCADE,
            UNIQUE (session_id, user_id)
        )
    ");

    // cultural_content
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS cultural_content (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            language_id  INT NOT NULL,
            title        VARCHAR(255) NOT NULL,
            content      TEXT,
            content_type VARCHAR(50) DEFAULT 'article',
            category     VARCHAR(100),
            region       VARCHAR(100),
            media_url    VARCHAR(500),
            author       VARCHAR(255),
            published_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (language_id) REFERENCES languages(id) ON DELETE CASCADE
        )
    ");

    // daily_goals
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS daily_goals (
            id                INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id           INT NOT NULL,
            target_minutes    INT DEFAULT 30,
            target_lessons    INT DEFAULT 1,
            date              DATE NOT NULL,
            completed_minutes INT DEFAULT 0,
            completed_lessons INT DEFAULT 0,
            is_achieved       INTEGER DEFAULT 0,
            created_at        DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE (user_id, date)
        )
    ");

    // livekit_rooms
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS livekit_rooms (
            id               INTEGER PRIMARY KEY AUTOINCREMENT,
            room_name        VARCHAR(255) UNIQUE NOT NULL,
            title            VARCHAR(255) NOT NULL,
            host_user_id     INT NOT NULL,
            language_id      INT,
            max_participants INT DEFAULT 10,
            status           VARCHAR(50) DEFAULT 'active',
            created_at       DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (host_user_id) REFERENCES users(id)     ON DELETE CASCADE,
            FOREIGN KEY (language_id)  REFERENCES languages(id) ON DELETE SET NULL
        )
    ");

    // livekit_room_participants
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS livekit_room_participants (
            id        INTEGER PRIMARY KEY AUTOINCREMENT,
            room_id   INT NOT NULL,
            user_id   INT NOT NULL,
            joined_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            left_at   DATETIME,
            FOREIGN KEY (room_id) REFERENCES livekit_rooms(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id)         ON DELETE CASCADE,
            UNIQUE (room_id, user_id)
        )
    ");

    // webrtc_signals
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS webrtc_signals (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id   INT NOT NULL,
            from_user_id INT NOT NULL,
            to_user_id   INT,
            signal_type  VARCHAR(20) NOT NULL,
            payload      TEXT NOT NULL,
            consumed     INTEGER DEFAULT 0,
            created_at   DATETIME DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (session_id)   REFERENCES live_practice_sessions(id) ON DELETE CASCADE,
            FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (to_user_id)   REFERENCES users(id) ON DELETE CASCADE
        )
    ");

    // Indexes for webrtc_signals (mirrors the PostgreSQL schema)
    $pdo->exec("
        CREATE INDEX IF NOT EXISTS idx_webrtc_signals_session
            ON webrtc_signals(session_id, consumed, created_at)
    ");
    $pdo->exec("
        CREATE INDEX IF NOT EXISTS idx_webrtc_signals_to_user
            ON webrtc_signals(to_user_id, consumed)
    ");

    $pdo->exec('COMMIT');

    // ------------------------------------------------------------------ //
    //  Seed data                                                           //
    // ------------------------------------------------------------------ //

    // Languages — insert only if the table is empty
    $count = (int) $pdo->query("SELECT COUNT(*) FROM languages")->fetchColumn();
    if ($count === 0) {
        $pdo->exec("
            INSERT INTO languages (name, code, region, description) VALUES
            ('Bulu',     'bul', 'South Region',    'Bantu language spoken by the Bulu people of Cameroon'),
            ('Beti',     'bet', 'Center Region',   'Bantu language spoken by the Beti people'),
            ('Bamileke', 'bam', 'West Region',     'Grassfields Bantu language spoken by the Bamileke people'),
            ('Ewondo',   'ewn', 'Center Region',   'Bantu language spoken in the Centre Region'),
            ('Douala',   'dua', 'Littoral Region', 'Bantu language spoken by the Douala people')
        ");
    }

    // Test user — insert only if not already present
    $testUser = $pdo->query("SELECT id FROM users WHERE email = 'test@lingocameroon.com'")->fetch();
    if (!$testUser) {
        // Password: password123  (bcrypt hash)
        $pdo->exec("
            INSERT INTO users (email, password_hash, first_name, last_name, level) VALUES
            ('test@lingocameroon.com',
             '\$2y\$10\$PZgNKOOkrqH/PXNR7.KUuO/WfQr7FhBzA8xjtcgC5KCbid/zrySeK',
             'Mbolo', 'Student', 'Intermediate')
        ");
    }

    // Vocabulary — insert only if the table is empty
    $vocabCount = (int) $pdo->query("SELECT COUNT(*) FROM vocabulary")->fetchColumn();
    if ($vocabCount === 0) {
        $pdo->exec("
            INSERT INTO vocabulary (language_id, word, translation, phonetic, example_sentence, category, difficulty_level) VALUES
            (1, 'Mbolo',    'Hello / Greetings', 'MBO-lo',    'Mbolo! Ye o yé mvaé?',  'Greetings', 'Beginner'),
            (1, 'Ambe',     'Who',               'AM-be',     'Ambe a yé?',             'Pronouns',  'Beginner'),
            (1, 'Akiba',    'Thank you',          'a-KI-ba',   'Akiba mbamba!',          'Greetings', 'Beginner'),
            (1, 'Mvaé',     'Good / Well',        'M-VAE',     'Me yé mvaé',             'Adjectives','Beginner'),
            (1, 'Nlem',     'Heart / Mind',       'N-LEM',     'Nlem nga be',            'Body',      'Beginner'),
            (1, 'Bana',     'Children',           'BA-na',     'Bana ba yé mvaé',        'Family',    'Beginner'),
            (2, 'Mbombolo', 'Hello',              'MBOM-bo-lo','Mbombolo, nde?',         'Greetings', 'Beginner'),
            (2, 'Ane',      'Mother',             'A-NE',      'Ane a yé mvaé',          'Family',    'Beginner'),
            (2, 'Ese',      'House',              'E-SE',      'Ese nga be',             'Places',    'Beginner')
        ");
    }

    // Cultural content — insert only if the table is empty
    $contentCount = (int) $pdo->query("SELECT COUNT(*) FROM cultural_content")->fetchColumn();
    if ($contentCount === 0) {
        $stmt = $pdo->prepare("
            INSERT INTO cultural_content (language_id, title, content, content_type, category, region, author)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");

        $articles = [
            [1, 'The Legend of the Bamoun King',
             'The Bamoun Kingdom, located in the Western Grassfields of Cameroon, has a rich history dating back to the 14th century. The Fon (king) of Bamoun is not only a political leader but also a spiritual figure who embodies the wisdom and traditions of the people. The famous King Njoya invented the Bamoun script, one of the few indigenous writing systems in Africa.',
             'article', 'History', 'West Region', 'Mboa Team'],
            [3, 'Traditions of the West',
             "The Bamileke people are renowned for their intricate social structures and the breathtaking Fon's palaces. The Ndop cloth, with its symbolic geometric patterns, tells stories of lineage, status, and spiritual beliefs. The Lali dance, performed during important ceremonies, connects the living with their ancestors through rhythm and movement.",
             'article', 'Culture', 'Western Grassfields', 'Mboa Team'],
            [5, 'Littoral Stories: The Ngondo Festival',
             'The Ngondo festival is an annual celebration of the Sawa people along the Wouri River in Douala. It honors the spirits of the water and celebrates the maritime heritage of the coastal communities. The festival features traditional music, dance, and the famous Makossa rhythm that has influenced African music worldwide.',
             'article', 'Festival', 'Littoral Region', 'Mboa Team'],
            [4, 'Northern History: The Mandara Kingdom',
             'From the Mandara Mountains to the Sahel plains, the northern regions of Cameroon hold ancient civilizations that shaped the cultural landscape. The Musgum people built remarkable domed clay structures that remain architectural marvels today.',
             'article', 'History', 'Far North', 'Mboa Team'],
            [2, 'Beti Oral Traditions',
             'The Beti people of the Center Region have a rich tradition of oral storytelling. Tales of the tortoise, the leopard, and the elephant teach moral lessons and preserve the wisdom of generations. These stories are traditionally told around the fire in the evening.',
             'article', 'Storytelling', 'Center Region', 'Mboa Team'],
        ];

        foreach ($articles as $row) {
            $stmt->execute($row);
        }
    }
}
