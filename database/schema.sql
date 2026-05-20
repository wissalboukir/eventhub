-- ╔══════════════════════════════════════════════════════════════════════════╗
-- ║  EventHub Pro — database/schema.sql                                      ║
-- ║  Schéma complet de la base de données                                   ║
-- ║  ENSA Marrakech — Examen PHP Avancé                                      ║
-- ╠══════════════════════════════════════════════════════════════════════════╣
-- ║  STATUT   : ✅ Partie 1.1 & Partie 2 — Unifié & Complet                  ║
-- ║  MOTEUR   : InnoDB  |  CHARSET : utf8mb4_unicode_ci                      ║
-- ╠══════════════════════════════════════════════════════════════════════════╣
-- ║  TABLES                                                                  ║
-- ║    1. users          — comptes organisateurs et participants             ║
-- ║    2. categories     — classification des événements                      ║
-- ║    3. events         — événements (+ colonne alert_sent Partie 2.2)      ║
-- ║    4. registrations  — inscriptions des participants                      ║
-- ║    5. mail_logs      — historique des envois et journalisation des pannes ║
-- ╠══════════════════════════════════════════════════════════════════════════╣
-- ║  CONTRAINTES FK                                                          ║
-- ║    events.organizer_id   → users(id)       ON DELETE SET NULL            ║
-- ║    registrations.event_id → events(id)     ON DELETE CASCADE             ║
-- ║    mail_logs.event_id    → events(id)       ON DELETE SET NULL            ║
-- ╠══════════════════════════════════════════════════════════════════════════╣
-- ║  INDEX                                                                   ║
-- ║    idx_events_date_category    — optimise searchEvents()                 ║
-- ║    idx_registrations_event_id  — optimise la vérification de capacité    ║
-- ╠══════════════════════════════════════════════════════════════════════════╣
-- ║  DONNÉES DE TEST                                                         ║
-- ║    4 catégories · 5 utilisateurs (1 orga + 4 participants)                ║
-- ║    3 événements · 7 inscriptions                                          ║
-- ╚══════════════════════════════════════════════════════════════════════════╝
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
-- ════════════════════════════════════════════════════════════════════════════
-- BASE DE DONNÉES
-- ════════════════════════════════════════════════════════════════════════════
CREATE DATABASE IF NOT EXISTS eventhub_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE eventhub_db;
-- ════════════════════════════════════════════════════════════════════════════
-- TABLE : users
-- ════════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS users;
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    -- hash bcrypt ($2y$10$...)
    role ENUM('organizer', 'participant') NOT NULL DEFAULT 'participant',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- ════════════════════════════════════════════════════════════════════════════
-- TABLE : categories
-- ════════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS categories;
CREATE TABLE categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(50) NOT NULL UNIQUE,
    -- identifiant court : 'tech', 'design' ...
    label VARCHAR(100) NOT NULL,
    -- libellé affiché : 'Tech', 'Design' ...
    color_primary VARCHAR(7) NOT NULL DEFAULT '#2563EB',
    -- couleur principale (hex #RRGGBB)
    color_light VARCHAR(7) NOT NULL DEFAULT '#DBEAFE' -- couleur de fond clair
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- ════════════════════════════════════════════════════════════════════════════
-- TABLE : events
-- ════════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS events;
CREATE TABLE events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    event_date DATETIME NOT NULL,
    location VARCHAR(255) NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL CHECK (capacity > 0),
    category VARCHAR(50) NOT NULL,
    -- slug référençant categories.slug
    organizer_email VARCHAR(255) NOT NULL,
    organizer_id INT UNSIGNED NULL,
    -- NULL si l'organisateur est supprimé
    alert_sent TINYINT(1) NOT NULL DEFAULT 0,
    -- ✅ Intégré nativement (0 = non envoyée · 1 = déjà envoyée)
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_events_organizer FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE
    SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- ════════════════════════════════════════════════════════════════════════════
-- TABLE : registrations
-- ════════════════════════════════════════════════════════════════════════════
DROP TABLE IF EXISTS registrations;
CREATE TABLE registrations (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    event_id INT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    -- nom saisi par le participant
    email VARCHAR(255) NOT NULL,
    -- email saisi par le participant
    token VARCHAR(64) NOT NULL UNIQUE,
    -- jeton désinscription (hex 64 car.)
    registered_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_registrations_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT uq_registrations_event_email UNIQUE KEY (event_id, email)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- ════════════════════════════════════════════════════════════════════════════
-- TABLE : mail_logs
-- ════════════════════════════════════════════════════════════════════════════
-- ✅ Unifiée : fusionne les besoins d'audit de la partie 1 et les logs de pannes de la partie 2.1
DROP TABLE IF EXISTS mail_logs;
CREATE TABLE mail_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    type ENUM(
        'confirmation',
        'capacity_alert',
        'ticket',
        'other'
    ) NOT NULL,
    recipient VARCHAR(255) NOT NULL,
    event_id INT UNSIGNED NULL,
    -- NULL autorisé (mail sans événement)
    error_message TEXT NULL,
    -- ✅ NULL = envoi réussi · TEXT = message de l'exception PHPMailer
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mail_logs_event FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE
    SET NULL ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
-- ════════════════════════════════════════════════════════════════════════════
-- INDEX DE PERFORMANCE
-- ════════════════════════════════════════════════════════════════════════════
CREATE INDEX idx_events_date_category ON events (event_date, category);
CREATE INDEX idx_registrations_event_id ON registrations (event_id);
-- ════════════════════════════════════════════════════════════════════════════
-- DONNÉES DE TEST
-- ════════════════════════════════════════════════════════════════════════════
-- ── 1. Catégories ────────────────────────────────────────────────────────────
INSERT INTO categories (slug, label, color_primary, color_light)
VALUES ('tech', 'Tech', '#2563EB', '#DBEAFE'),
    ('design', 'Design', '#7C3AED', '#EDE9FE'),
    ('business', 'Business', '#EA580C', '#FEF3C7'),
    ('science', 'Science', '#16A34A', '#DCFCE7');
-- ── 2. Utilisateurs ──────────────────────────────────────────────────────────
INSERT INTO users (name, email, password, role)
VALUES (
        'Organisateur ENSA',
        'orga@ensa.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'organizer'
    ),
    (
        'Yassine El Fassi',
        'yassine@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    ),
    (
        'Salma Benali',
        'salma@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    ),
    (
        'Mehdi Khalil',
        'mehdi@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    ),
    (
        'Zineb Moussaoui',
        'zineb@example.ma',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'participant'
    );
-- ── 3. Événements ────────────────────────────────────────────────────────────
INSERT INTO events (
        title,
        description,
        event_date,
        location,
        capacity,
        category,
        organizer_email,
        organizer_id,
        alert_sent
    )
VALUES (
        'DevFest Marrakech 2025',
        'La grande conférence tech de Marrakech. Talks, ateliers pratiques et networking avec les professionnels du secteur.',
        '2025-09-20 09:00:00',
        'ENSA Marrakech — Grand Amphi',
        200,
        'tech',
        'orga@ensa.ma',
        1,
        0
    ),
    (
        'UX Design Workshop',
        'Atelier intensif de design UX : prototypage Figma, tests utilisateurs et design systems. Places très limitées.',
        '2025-07-28 14:00:00',
        'École Nationale des Arts, Marrakech',
        30,
        'design',
        'orga@ensa.ma',
        1,
        0
    ),
    (
        'PHP & MVC Day',
        'Journée dédiée à PHP 8.x, architecture MVC native, bonnes pratiques PDO et sécurité des applications web.',
        '2025-11-08 09:30:00',
        'ENSA Marrakech — Salle TP Informatique',
        5,
        'tech',
        'orga@ensa.ma',
        1,
        1
    );
-- ── 4. Inscriptions ──────────────────────────────────────────────────────────
INSERT INTO registrations (event_id, name, email, token)
VALUES -- DevFest Marrakech 2025 (event_id = 1)
    (
        1,
        'Yassine El Fassi',
        'yassine@example.ma',
        'a1f3c2e4b5d6a1f3c2e4b5d6a1f3c2e4b5d6a1f3c2e4b5d6a1f3c2e4b5d6a1f3'
    ),
    (
        1,
        'Salma Benali',
        'salma@example.ma',
        'b2e4d6c8a0f1b2e4d6c8a0f1b2e4d6c8a0f1b2e4d6c8a0f1b2e4d6c8a0f1b2e4'
    ),
    -- UX Design Workshop (event_id = 2)
    (
        2,
        'Mehdi Khalil',
        'mehdi@example.ma',
        'c3f5a7e9d1b3c3f5a7e9d1b3c3f5a7e9d1b3c3f5a7e9d1b3c3f5a7e9d1b3c3f5'
    ),
    -- PHP & MVC Day (event_id = 3) — 4 inscrits sur 5 places → alert_sent = 1
    (
        3,
        'Yassine El Fassi',
        'yassine@example.ma',
        'd4a6b8c0e2f4d4a6b8c0e2f4d4a6b8c0e2f4d4a6b8c0e2f4d4a6b8c0e2f4d4a6'
    ),
    (
        3,
        'Salma Benali',
        'salma@example.ma',
        'e5b7c9d1f3a5e5b7c9d1f3a5e5b7c9d1f3a5e5b7c9d1f3a5e5b7c9d1f3a5e5b7'
    ),
    (
        3,
        'Mehdi Khalil',
        'mehdi@example.ma',
        'f6c8d0e2a4b6f6c8d0e2a4b6f6c8d0e2a4b6f6c8d0e2a4b6f6c8d0e2a4b6f6c8'
    ),
    (
        3,
        'Zineb Moussaoui',
        'zineb@example.ma',
        '1a2b3c4d5e6f7a8b9c0d1e2f3a4b5c6d7e8f9a0b1c2d3e4f5a6b7c8d9e0f1a2b'
    );
SET FOREIGN_KEY_CHECKS = 1;