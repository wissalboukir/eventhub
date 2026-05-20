<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║   EventHub Pro — events/create.php                           ║
 * ║   Création d'un événement                                    ║
 * ║   ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ CORRIGÉ — Partie 1.2
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');

require_once __DIR__ . '/../config/db.php';

// ── Point d'entrée ────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Méthode non autorisée.']);
    exit;
}

// Lecture du body JSON
$body = file_get_contents('php://input');
$data = json_decode($body, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Données JSON invalides.']);
    exit;
}

// ✅ CORRECTION 1.2 : Validation et assainissement des champs obligatoires
$required = ['title', 'description', 'date', 'location', 'capacity', 'category', 'organizer_email'];
$errors = [];

foreach ($required as $field) {
    if (!isset($data[$field]) || trim((string)$data[$field]) === '') {
        $errors[] = "Le champ '{$field}' est obligatoire.";
    }
}

// Validation spécifique : Email valide
if (isset($data['organizer_email']) && !filter_var($data['organizer_email'], FILTER_VALIDATE_EMAIL)) {
    $errors[] = "L'adresse email de l'organisateur n'est pas valide.";
}

// Validation spécifique : Capacité doit être un entier positif
if (isset($data['capacity']) && (!is_numeric($data['capacity']) || intval($data['capacity']) <= 0)) {
    $errors[] = "La capacité doit être un nombre entier positif.";
}

// Si des erreurs de validation existent, on arrête le script immédiatement
if (!empty($errors)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'errors' => $errors]);
    exit;
}

try {
    $pdo = getDB();
    
    // Appel de la fonction sécurisée qui retourne désormais l'ID du nouvel événement
    $eventId = createEvent($pdo, $data);

    http_response_code(201); // 201 Created est plus sémantique pour une création
    echo json_encode([
        'success'  => true,
        'event_id' => $eventId,
        'message'  => 'Événement créé avec succès.'
    ]);

} catch (PDOException $e) {
    // ✅ CORRECTION 1.2 : Gestion d'exception PDO pour ne pas divulguer de détails sensibles
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur de base de données lors de la création de l\'événement.']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}

// ═════════════════════════════════════════════════════════════════════════
// FONCTION PRINCIPALE CORRIGÉE
// ═════════════════════════════════════════════════════════════════════════

/**
 * Insère un nouvel événement en base de données de manière sécurisée.
 *
 * @param  PDO   $pdo
 * @param  array $data  Données issues du formulaire
 * @return string       Retourne l'ID du dernier élément inséré (lastInsertId)
 * @throws Exception    Si l'exécution de la requête échoue
 */
function createEvent(PDO $pdo, array $data): string
{
    // CORRECTION BUG 1 & 2 : Utilisation d'une requête préparée avec des marqueurs dynamiques (:param) 
    // au lieu d'une concaténation directe afin de neutraliser définitivement les risques d'injection SQL.
    $sql = "INSERT INTO events (title, description, event_date, location, capacity, category, organizer_email, created_at)
            VALUES (:title, :description, :event_date, :location, :capacity, :category, :organizer_email, NOW())";

    // Préparation de la requête par le moteur PDO
    $stmt = $pdo->prepare($sql);

    // CORRECTION BUG 3 : Liaison sécurisée des valeurs et exécution. 
    // filter_var ou l'échappement basique sont appliqués implicitement ici par PDO grâce aux requêtes préparées.
    $execute = $stmt->execute([
        ':title'           => htmlspecialchars(trim($data['title']), ENT_QUOTES, 'UTF-8'), // Protection XSS au passage
        ':description'     => htmlspecialchars(trim($data['description']), ENT_QUOTES, 'UTF-8'),
        ':event_date'      => $data['date'], // Format attendu YYYY-MM-DD
        ':location'        => htmlspecialchars(trim($data['location']), ENT_QUOTES, 'UTF-8'),
        ':capacity'        => intval($data['capacity']), // Cast explicite en entier pour coller au type de la table
        ':category'        => htmlspecialchars(trim($data['category']), ENT_QUOTES, 'UTF-8'),
        ':organizer_email' => filter_var(trim($data['organizer_email']), FILTER_SANITIZE_EMAIL)
    ]);

    // CORRECTION BUG 4 : Ne retourne plus bêtement 'true'. On vérifie si execute() a fonctionné.
    if ($execute) {
        // Retourne l'ID généré pour confirmer l'insertion réelle et permettre au JS de l'utiliser
        return $pdo->lastInsertId();
    } else {
        // En cas d'échec d'exécution, on lève une exception interceptée par le bloc try/catch global
        throw new Exception("L'insertion de l'événement a échoué.");
    }
}