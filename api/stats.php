<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  EventHub Pro — api/stats.php                                ║
 * ║  Endpoint AJAX — Statistiques temps réel (Dashboard)         ║
 * ║  ENSA Marrakech — Examen PHP Avancé                          ║
 * ╚══════════════════════════════════════════════════════════════╝
 */

// Configuration des en-têtes pour interdire la mise en cache du flux JSON en temps réel
header('Content-Type: application/json');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// Démarrage sécurisé de la session si elle n'est pas déjà active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

try {
    // ════════════════════════════════════════════════════════════════════════
    // 1. CONTRÔLE D'ACCÈS ET SÉCURITÉ DES SESSIONS
    // ════════════════════════════════════════════════════════════════════════
    if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'organizer') {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'error'   => 'Accès refusé. Autorisation réservée aux organisateurs.'
        ]);
        exit;
    }

    $pdo = getDB();

    // ════════════════════════════════════════════════════════════════════════
    // 2. REQUÊTE PRINCIPALE : STATISTIQUES INDIVIDUELLES ET GLOBALES (Évite le N+1)
    // ════════════════════════════════════════════════════════════════════════
    // Cette requête calcule le taux de remplissage pour chaque événement à la volée.
    // Utilisation de IFNULL pour éviter les valeurs de retour à NULL si l'événement n'a aucun inscrit.
    $sqlEvents = "
        SELECT 
            e.id,
            e.title,
            e.capacity,
            COUNT(r.id) as registered,
            ROUND(IFNULL((COUNT(r.id) / e.capacity) * 100, 0)) as fill_pct
        FROM events e
        LEFT JOIN registrations r ON e.id = r.event_id
        GROUP BY e.id
        ORDER BY e.id DESC
    ";
    
    $stmtEvents = $pdo->query($sqlEvents);
    $perEvent = $stmtEvents->fetchAll(PDO::FETCH_ASSOC);

    // Initialisation des variables d'agrégation manuelle pour le Summary (Optimisation de bande passante/performance)
    $totalEvents = count($perEvent);
    $totalRegistered = 0;
    $sumFillPct = 0;
    $alertCount = 0;

    // Formatage des types natifs et calculs des agrégats à partir du tableau déjà chargé
    foreach ($perEvent as &$event) {
        $event['id'] = (int)$event['id'];
        $event['capacity'] = (int)$event['capacity'];
        $event['registered'] = (int)$event['registered'];
        $event['fill_pct'] = (int)$event['fill_pct'];
        $event['is_full'] = ($event['registered'] >= $event['capacity']);

        // Accumulation pour les indicateurs globaux
        $totalRegistered += $event['registered'];
        $sumFillPct += $event['fill_pct'];
        if ($event['fill_pct'] >= 80) {
            $alertCount++;
        }
    }
    unset($event); // Rupture de la référence mémoire de la boucle

    $avgFillPct = $totalEvents > 0 ? round($sumFillPct / $totalEvents) : 0;

    // ════════════════════════════════════════════════════════════════════════
    // 3. REQUÊTE COMPLÉMENTAIRE : INSCRIPTIONS DES DERNIÈRES 24 HEURES
    // ════════════════════════════════════════════════════════════════════════
    $sqlNew24h = "SELECT COUNT(id) FROM registrations WHERE registered_at >= NOW() - INTERVAL 1 DAY";
    $newLast24h = (int)$pdo->query($sqlNew24h)->fetchColumn();

    // ════════════════════════════════════════════════════════════════════════
    // 4. CONSTRUCTION DU TOP 3 (Tri en mémoire PHP pour économiser une requête SQL)
    // ════════════════════════════════════════════════════════════════════════
    $top3Data = $perEvent;
    usort($top3Data, function($a, $b) {
        return $b['fill_pct'] <=> $a['fill_pct']; // Tri décroissant du pourcentage
    });
    $top3 = array_slice($top3Data, 0, 3);
    
    // Formatage strict de la sortie du Top 3 selon le schéma requis
    $top3 = array_map(function($item) {
        return [
            'id'       => $item['id'],
            'title'    => $item['title'],
            'fill_pct' => $item['fill_pct'],
            'reg'      => $item['registered']
        ];
    }, $top3);

    // ════════════════════════════════════════════════════════════════════════
    // 5. REQUÊTE CHRONOLOGIQUE : INSCRIPTIONS SUR LES 7 DERNIERS JOURS
    // ════════════════════════════════════════════════════════════════════════
    $sqlHistory = "
        SELECT 
            DATE(registered_at) as day,
            COUNT(id) as count
        FROM registrations
        WHERE registered_at >= CURDATE() - INTERVAL 6 DAY
        GROUP BY DATE(registered_at)
        ORDER BY day ASC
    ";
    $stmtHistory = $pdo->query($sqlHistory);
    $historyRaw = $stmtHistory->fetchAll(PDO::FETCH_ASSOC);

    // Remplissage des jours vides (Zero-filling) pour assurer la continuité du graphique JS/PDF
    $registrationsByDay = [];
    for ($i = 6; $i >= 0; $i--) {
        $dateStr = date('Y-m-d', strtotime("-$i days"));
        $registrationsByDay[$dateStr] = 0;
    }
    foreach ($historyRaw as $row) {
        $registrationsByDay[$row['day']] = (int)$row['count'];
    }
    
    // Remodelage de la structure pour coller à la signature JSON attendue
    $formattedHistory = [];
    foreach ($registrationsByDay as $day => $count) {
        $formattedHistory[] = ['day' => $day, 'count' => $count];
    }

    // ════════════════════════════════════════════════════════════════════════
    // 6. ✨ FONCTIONNALITÉ CRÉATIVE AJAX BONUS — ÉTAT DE SATURATION CHRONIQUE
    // ════════════════════════════════════════════════════════════════════════
    /*
     * DESCRIPTION DU POINT CRÉATIF AJOUTÉ :
     * Plutôt que de simplement lister les événements, cette fonctionnalité calcule
     * la "vitesse d'inscription" (momentum) et identifie les événements à risque critique.
     * Si un événement est à plus de 90% et a reçu au moins une inscription dans les dernières 24h,
     * il reçoit l'étiquette 'critical_attention' => true.
     * 
     * Utilité Métier : Permet au script front-end (app.js) d'appliquer instantanément une classe CSS 
     * d'animation clignotante rouge sur le tableau de bord pour forcer l'attention de l'organisateur.
     */
    $sqlRecentRegs = "SELECT DISTINCT event_id FROM registrations WHERE registered_at >= NOW() - INTERVAL 1 DAY";
    $recentActiveEventIds = $pdo->query($sqlRecentRegs)->fetchAll(PDO::FETCH_COLUMN);

    foreach ($perEvent as &$event) {
        $event['critical_attention'] = ($event['fill_pct'] >= 90 && in_array($event['id'], $recentActiveEventIds));
    }
    unset($event);

    // ════════════════════════════════════════════════════════════════════════
    // 7. COMPILATION ET ENVOI DE LA RÉPONSE
    // ════════════════════════════════════════════════════════════════════════
    echo json_encode([
        'success'      => true,
        'generated_at' => date('Y-m-d H:i:s'),
        'summary'      => [
            'total_events'     => $totalEvents,
            'total_registered' => $totalRegistered,
            'new_last_24h'     => $newLast24h,
            'avg_fill_pct'     => $avgFillPct,
            'alert_count'      => $alertCount
        ],
        'top3'                 => $top3,
        'per_event'            => $perEvent,
        'registrations_by_day' => $formattedHistory
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    // Capturation transparente des anomalies de la base de données sans fuite d'informations sensibles
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Une erreur de base de données est survenue lors de l\'exécution du tableau de bord.'
    ]);
    error_log("[Stats API Error] " . $e->getMessage());
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error'   => 'Erreur système interne.'
    ]);
}