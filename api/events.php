<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — api/events.php                              ║
 * ║  Endpoint AJAX — Liste et recherche des événements          ║
 * ║  ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ Complet — Partie 1.3
 *
 * IMPLÉMENTÉ :
 *   ✅  searchEvents() — filtres dynamiques combinables (AND)
 *   ✅  Requêtes préparées uniquement (zéro concaténation de valeurs)
 *   ✅  Pagination : LIMIT / OFFSET + requête COUNT séparée
 *   ✅  Champs calculés : registered_count, available_places, fill_percentage
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../config/db.php';

// ── Lecture des paramètres (GET ou POST JSON) ─────────────────────────────
$params = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body   = file_get_contents('php://input');
    $params = json_decode($body, true) ?? [];
} else {
    $params = $_GET;
}

$keyword   = isset($params['keyword'])    ? trim($params['keyword'])    : '';
$category  = isset($params['category'])   ? trim($params['category'])   : '';
$dateFrom  = isset($params['date_from'])  ? trim($params['date_from'])  : '';
$dateTo    = isset($params['date_to'])    ? trim($params['date_to'])    : '';
$hasPlaces = isset($params['has_places']) ? (bool)$params['has_places'] : false;
$page      = isset($params['page'])       ? max(1, (int)$params['page']): 1;
$perPage   = 6;

try {
    $pdo    = getDB();
    $result = searchEvents($pdo, $keyword, $category, $dateFrom, $dateTo, $hasPlaces, $page, $perPage);

    echo json_encode([
        'success' => true,
        'data'    => $result['events'],
        'meta'    => [
            'total'    => $result['total'],
            'page'     => $page,
            'per_page' => $perPage,
            'pages'    => ceil($result['total'] / $perPage),
        ]
    ]);

} catch (Exception $e) {
    error_log('[EventHub] api/events.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Erreur serveur.']);
}


// ═════════════════════════════════════════════════════════════════════════
// searchEvents() — Filtres dynamiques + Pagination
// ═════════════════════════════════════════════════════════════════════════
//
// STRATÉGIE CHOISIE : tableau $conditions[] + tableau $bindings[]
// ───────────────────────────────────────────────────────────────
// Chaque filtre actif ajoute :
//   • une chaîne SQL dans $conditions[]  (ex. 'e.category = :category')
//   • une entrée nommée dans $bindings[] (ex. [':category' => 'tech'])
//
// La clause WHERE finale est assemblée avec implode(' AND ', $conditions).
// Les valeurs ne sont jamais concaténées directement dans la chaîne SQL :
// PDO les lie via execute($bindings) → aucun risque d'injection SQL.
//
// Pourquoi des paramètres NOMMÉS (:nom) plutôt que positionnels (?) ?
//   → Avec les paramètres positionnels, l'ordre des bindings doit
//     correspondre exactement à l'ordre des ? dans la requête.
//     Comme les filtres sont optionnels, cet ordre varie à chaque appel
//     et devient difficile à maintenir. Les paramètres nommés éliminent
//     ce problème : chaque binding est identifié par son nom, indépendamment
//     de l'ordre dans lequel il apparaît dans la requête.
//
// Cas particulier — $hasPlaces (HAVING vs WHERE) :
//   Ce filtre porte sur available_places, un champ CALCULÉ par un agrégat
//   (capacity - COUNT(r.id)). Les alias de SELECT ne sont pas disponibles
//   dans WHERE (évalué avant SELECT). On utilise donc HAVING qui s'exécute
//   APRÈS le GROUP BY et peut filtrer sur les valeurs agrégées.
//
// Pagination :
//   Deux requêtes sont exécutées avec les MÊMES $conditions et $bindings :
//     1. SELECT … LIMIT :limit OFFSET :offset  → les lignes de la page
//     2. SELECT COUNT(*) FROM (…) AS sub        → le total pour les métadonnées
//   Les paramètres LIMIT et OFFSET sont bindés séparément via bindValue()
//   avec PDO::PARAM_INT pour garantir des entiers (LIMIT n'accepte pas
//   les chaînes que PDO envoie par défaut).
// ═════════════════════════════════════════════════════════════════════════

/**
 * Recherche des événements avec filtres dynamiques combinables.
 *
 * @param PDO    $pdo
 * @param string $keyword     Recherche dans title et description (LIKE %…%)
 * @param string $category    Filtre par catégorie exacte (slug)
 * @param string $dateFrom    Date minimum inclusive (format Y-m-d)
 * @param string $dateTo      Date maximum inclusive (format Y-m-d)
 * @param bool   $hasPlaces   Si true : exclure les événements complets (places = 0)
 * @param int    $page        Numéro de page courant (≥ 1)
 * @param int    $perPage     Nombre de résultats par page
 * @return array              ['events' => array, 'total' => int]
 */
function searchEvents(
    PDO    $pdo,
    string $keyword   = '',
    string $category  = '',
    string $dateFrom  = '',
    string $dateTo    = '',
    bool   $hasPlaces = false,
    int    $page      = 1,
    int    $perPage   = 6
): array {

    // ── Clause SELECT de base ─────────────────────────────────────────
    $baseSelect = "
        SELECT
            e.id,
            e.title,
            e.description,
            e.event_date,
            e.location,
            e.capacity,
            e.category,
            e.organizer_email,
            COUNT(r.id)                             AS registered_count,
            (e.capacity - COUNT(r.id))              AS available_places,
            ROUND(COUNT(r.id) / e.capacity * 100)   AS fill_percentage
        FROM   events e
        LEFT JOIN registrations r ON r.event_id = e.id
    ";

    // ── Accumulation des conditions et des bindings ───────────────────
    $conditions = [];
    $bindings   = [];

    // Filtre 1 — Mot-clé : recherche dans le titre ET la description
    // LIKE avec wildcards → toujours via binding, jamais concaténé
    if ($keyword !== '') {
        $conditions[]        = '(e.title LIKE :keyword OR e.description LIKE :keyword)';
        $bindings[':keyword'] = '%' . $keyword . '%';
    }

    // Filtre 2 — Catégorie exacte (slug : 'tech', 'design', …)
    if ($category !== '') {
        $conditions[]         = 'e.category = :category';
        $bindings[':category'] = $category;
    }

    // Filtre 3 — Date minimum : seuls les événements à partir de $dateFrom
    // On compare à minuit du jour choisi (00:00:00) pour inclure toute la journée
    if ($dateFrom !== '') {
        $conditions[]          = 'e.event_date >= :date_from';
        $bindings[':date_from'] = $dateFrom . ' 00:00:00';
    }

    // Filtre 4 — Date maximum : seuls les événements jusqu'à $dateTo
    // On compare à 23:59:59 pour inclure toute la journée de fin
    if ($dateTo !== '') {
        $conditions[]        = 'e.event_date <= :date_to';
        $bindings[':date_to'] = $dateTo . ' 23:59:59';
    }

    // ── Assemblage de la clause WHERE ─────────────────────────────────
    $whereClause = '';
    if (!empty($conditions)) {
        $whereClause = 'WHERE ' . implode(' AND ', $conditions);
    }

    // ── Clause HAVING (filtre sur agrégat) ────────────────────────────
    // Filtre 5 — Places disponibles
    // HAVING et non WHERE car available_places est un alias d'agrégat
    // (calculé après GROUP BY, inaccessible dans WHERE)
    $havingClause = '';
    if ($hasPlaces) {
        $havingClause = 'HAVING available_places > 0';
    }

    // ── Requête COUNT pour la pagination ──────────────────────────────
    // On enveloppe la requête principale dans un sous-SELECT pour compter
    // le nombre de lignes APRÈS application de tous les filtres (y compris HAVING).
    // Cette approche est plus fiable que SQL_CALC_FOUND_ROWS (déprécié en MySQL 8+).
    $countSql = "
        SELECT COUNT(*) AS total
        FROM (
            {$baseSelect}
            {$whereClause}
            GROUP BY e.id
            {$havingClause}
        ) AS sub
    ";

    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($bindings);
    $total = (int) $stmtCount->fetchColumn();

    // ── Requête principale avec LIMIT / OFFSET ────────────────────────
    // LIMIT et OFFSET sont bindés avec PDO::PARAM_INT car PDO envoie toutes
    // les valeurs en tant que chaînes par défaut, et MySQL rejette
    // LIMIT '6' (chaîne) dans certaines configurations strictes.
    $offset = ($page - 1) * $perPage;

    $pageSql = "
        {$baseSelect}
        {$whereClause}
        GROUP BY e.id
        {$havingClause}
        ORDER BY e.event_date ASC
        LIMIT  :limit
        OFFSET :offset
    ";

    $stmtPage = $pdo->prepare($pageSql);

    // Binding des filtres textuels (chaînes)
    foreach ($bindings as $key => $value) {
        $stmtPage->bindValue($key, $value, PDO::PARAM_STR);
    }

    // Binding de la pagination (entiers stricts)
    $stmtPage->bindValue(':limit',  $perPage, PDO::PARAM_INT);
    $stmtPage->bindValue(':offset', $offset,  PDO::PARAM_INT);

    $stmtPage->execute();
    $events = $stmtPage->fetchAll(PDO::FETCH_ASSOC);

    return ['events' => $events, 'total' => $total];
}