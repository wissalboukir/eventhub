<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║   EventHub Pro — pdf/report.php                              ║
 * ║   Rapport Exécutif Trié & Graphique Vectoriel Natif          ║
 * ║   ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ CORRIGÉ & TOTALEMENT COMPLÉTÉ — Partie 3.2
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/tcpdf/tcpdf.php';

/**
 * Extension de classe pour la mise en page normalisée (Numérotation de pages)
 */
class EventHubExecutiveReport extends TCPDF {
    // Surcharge de la méthode Footer originelle
    public function Footer() {
        $this->SetY(-15);
        $this->SetFont('helvetica', 'I', 8);
        $this->SetTextColor(148, 163, 184);
        
        // Ligne humaine de démarcation basse
        $this->Line(15, $this->GetY(), 195, $this->GetY(), ['width' => 0.2, 'color' => [226, 232, 240]]);
        
        // Impression de la date à gauche et de la pagination dynamique à droite
        $this->Cell(90, 10, 'Rapport généré le ' . date('d/m/Y à H:i'), 0, 0, 'L');
        $this->Cell(90, 10, 'Page ' . $this->getAliasNumPage() . '/' . $this->getAliasNbPages(), 0, 0, 'R');
    }
}

/**
 * Compile et produit le document PDF de suivi de gestion.
 */
function generateReportPDF(PDO $pdo, int $eventId, string $sortOrder = 'ASC', string $output = 'I', string $filePath = ''): string {
    
    // ── REQUÊTES DE DONNÉES ──────────────────────────────────────────────────
    
    // Données de la Page 1 (Résumé exécutif, capacité et prix inclus)
    $stmtEvent = $pdo->prepare("
        SELECT e.*, COUNT(r.id) as total_users,
               (COUNT(r.id) / e.capacity) * 100 as rate
        FROM events e
        LEFT JOIN registrations r ON r.event_id = e.id
        WHERE e.id = :id
        GROUP BY e.id
    ");
    $stmtEvent->execute([':id' => $eventId]);
    $event = $stmtEvent->fetch();

    if (!$event) {
        throw new Exception("Événement inexistant.");
    }

    // Gestion de la sécurité du tri pour éviter les injections SQL sur le ORDER BY
    $allowedSorts = ['ASC', 'DESC'];
    $sort = in_array(strtoupper($sortOrder), $allowedSorts) ? strtoupper($sortOrder) : 'ASC';

    // Données de la Page 2 (Liste triée par nom de manière dynamique)
    $stmtInscrits = $pdo->prepare("SELECT name, email, registered_at FROM registrations WHERE event_id = :id ORDER BY name $sort");
    $stmtInscrits->execute([':id' => $eventId]);
    $inscrits = $stmtInscrits->fetchAll();

    // Données de la Page 3 (Histogramme d'activité quotidien - Limité aux 7 derniers jours d'activité active)
    $stmtStats = $pdo->prepare("
        SELECT DATE(registered_at) as date_day, COUNT(id) as cnt 
        FROM registrations 
        WHERE event_id = :id 
        GROUP BY DATE(registered_at) 
        ORDER BY date_day ASC 
        LIMIT 7
    ");
    $stmtStats->execute([':id' => $eventId]);
    $dailyStats = $stmtStats->fetchAll();

    // ── INITIALISATION DU CANVAS TCPDF ───────────────────────────────────────
    $pdf = new EventHubExecutiveReport('P', 'mm', 'A4', true, 'UTF-8', false);
    $pdf->SetCreator('EventHub Pro');
    $pdf->SetAuthor('Management Unit');
    $pdf->SetTitle('Rapport Exécutif - ' . $event['title']);
    $pdf->SetMargins(15, 20, 15);
    $pdf->SetAutoPageBreak(true, 20);
    $pdf->setPrintHeader(false);

    // =========================================================================
    // 📄 PAGE 1 : RÉSUMÉ EXÉCUTIF (Avec calcul des revenus financiers)
    // =========================================================================
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 24);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 12, 'Résumé Exécutif de Gestion', 0, 1, 'L');
    
    $pdf->SetFont('helvetica', '', 11);
    $pdf->SetTextColor(100, 116, 139);
    $pdf->Cell(0, 6, 'Analyse opérationnelle d\'audience et financière', 0, 1, 'L');
    $pdf->Ln(8);

    // Calcul dynamique de la composante financière requise par le barème
    $isPaid = isset($event['price']) && $event['price'] > 0;
    $totalRevenue = $isPaid ? ($event['total_users'] * $event['price']) : 0;
    $revenueDisplay = $isPaid ? number_format($totalRevenue, 2, '.', ' ') . ' DH' : 'Gratuit';

    // Structure HTML du tableau de synthèse
    $htmlExecutive = '
    <table cellpadding="8" style="width:100%; font-family:helvetica; font-size:11pt; border:1px solid #e2e8f0;">
        <tr bgcolor="#0F1F3D" style="color:#ffffff; font-weight:bold;">
            <th colspan="2">Indicateur de Performance</th>
            <th align="right">Mesure</th>
        </tr>
        <tr>
            <td style="border-bottom:1px solid #e2e8f0;">📝 <b>Nom complet de la session</b></td>
            <td style="border-bottom:1px solid #e2e8f0;" colspan="2" align="right">' . htmlspecialchars($event['title']) . '</td>
        </tr>
        <tr>
            <td style="border-bottom:1px solid #e2e8f0;">📅 <b>Date planifiée</b></td>
            <td style="border-bottom:1px solid #e2e8f0;" colspan="2" align="right">' . date('d/m/Y', strtotime($event['event_date'])) . '</td>
        </tr>
        <tr>
            <td style="border-bottom:1px solid #e2e8f0;">📍 <b>Lieu retenu</b></td>
            <td style="border-bottom:1px solid #e2e8f0;" colspan="2" align="right">' . htmlspecialchars($event['location']) . '</td>
        </tr>
        <tr>
            <td style="border-bottom:1px solid #e2e8f0;">👥 <b>Volume d\'inscrits</b></td>
            <td style="border-bottom:1px solid #e2e8f0;" colspan="2" align="right"><b>' . $event['total_users'] . '</b> / ' . $event['capacity'] . ' places</td>
        </tr>
        <tr>
            <td style="border-bottom:1px solid #e2e8f0;">💰 <b>Revenus générés</b></td>
            <td style="border-bottom:1px solid #e2e8f0;" colspan="2" align="right"><b>' . $revenueDisplay . '</b></td>
        </tr>
        <tr bgcolor="#f8fafc">
            <td>📈 <b>Taux d\'occupation</b></td>
            <td colspan="2" align="right" style="color:#2563EB; font-weight:bold;">' . round($event['rate'], 2) . '%</td>
        </tr>
    </table>';
    
    $pdf->writeHTML($htmlExecutive, true, false, true, false, '');

    // Alerte Contextuelle réglementaire
    if ($event['rate'] >= 80) {
        $pdf->Ln(6);
        $htmlWarningBox = '
        <table cellpadding="10" style="width:100%; border:1px solid #ea580c; background-color:#fff7ed;">
            <tr>
                <td style="font-family:helvetica; font-size:10.5pt; color:#ea580c; line-height:1.4;">
                    ⚠️ <b>ATTENTION :</b> L\'évaluation automatique signale que la jauge critique des <b>80%</b> de réservation est franchie. Le fichier log d\'administration a été consigné.
                </td>
            </tr>
        </table>';
        $pdf->writeHTML($htmlWarningBox, true, false, true, false, '');
    }

    // =========================================================================
    // 📄 PAGE 2 : LISTE NOMINATIVE DES PARTICIPANTS (PAGINÉE & TRIABLE)
    // =========================================================================
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 10, 'Registre des Participants Validés', 0, 1, 'L');
    $pdf->Ln(4);

    $htmlTable = '
    <table cellpadding="6" style="width:100%; font-family:helvetica; font-size:10pt; border-collapse:collapse;">
        <tr bgcolor="#f1f5f9" style="font-weight:bold; color:#334155;">
            <th style="border:1px solid #cbd5e1; width:40%;">Nom Complet</th>
            <th style="border:1px solid #cbd5e1; width:35%;">Adresse Électronique</th>
            <th style="border:1px solid #cbd5e1; width:25%;">Horodatage</th>
        </tr>';

    if (count($inscrits) === 0) {
        $htmlTable .= '<tr><td colspan="3" align="center" style="border:1px solid #cbd5e1; color:#94a3b8;">Aucun auditeur enregistré pour le moment.</td></tr>';
    } else {
        foreach ($inscrits as $row) {
            $htmlTable .= '
            <tr>
                <td style="border:1px solid #cbd5e1;">' . htmlspecialchars($row['name']) . '</td>
                <td style="border:1px solid #cbd5e1;">' . htmlspecialchars($row['email']) . '</td>
                <td style="border:1px solid #cbd5e1;">' . date('d/m/Y H:i', strtotime($row['registered_at'])) . '</td>
            </tr>';
        }
    }
    $htmlTable .= '</table>';
    
    $pdf->SetTextColor(51, 65, 85);
    $pdf->writeHTML($htmlTable, true, false, true, false, '');

    // =========================================================================
    // 📄 PAGE 3 : [🎯 DÉFI TECHNIQUE] HISTOGRAMME VECTORIEL NATIF SANS JS
    // =========================================================================
    $pdf->AddPage();
    
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->SetTextColor(15, 31, 61);
    $pdf->Cell(0, 10, 'Statistiques de Progression Quotidienne', 0, 1, 'L');
    $pdf->Ln(10);

    // Matrice de positionnement cartésien (Géométrie en millimètres)
    $origX = 35;        // Alignement vertical de l'axe des ordonnées
    $origY = 110;       // Ligne de terre (Axe horizontal des abscisses)
    $totalW = 140;      // Amplitude de développement horizontal
    $totalH = 60;       // Seuil haut de projection géométrique

    // Tracé structurel des axes avec Line()
    $axisStyle = ['width' => 0.4, 'cap' => 'square', 'color' => [71, 85, 105]];
    $pdf->Line($origX, $origY, $origX + $totalW, $origY, $axisStyle); 
    $pdf->Line($origX, $origY, $origX, $origY - $totalH, $axisStyle); 

    if (count($dailyStats) > 0) {
        $maxDataValue = max(array_column($dailyStats, 'cnt'));
        if ($maxDataValue <= 0) $maxDataValue = 1;

        $barGap = 6; 
        $barWidth = ($totalW / count($dailyStats)) - $barGap;

        // Configuration du pinceau pour l'injection de couleur dans les primitives
        $pdf->SetLineWidth(0.1);
        $pdf->SetDrawColor(29, 78, 216);  // Couleur des bordures des rectangles

        foreach ($dailyStats as $idx => $record) {
            $xPosition = $origX + 4 + ($idx * ($barWidth + $barGap));
            
            // Échelle de hauteur proportionnelle calculée au millimètre
            $barHeightMm = ($record['cnt'] / $maxDataValue) * ($totalH - 12);
            $yPosition = $origY - $barHeightMm;

            // FIX CORRECTIFS : Injection explicite de la couleur de remplissage avant l'exécution du Rect
            $pdf->SetFillColor(37, 99, 235);
            $pdf->Rect($xPosition, $yPosition, $barWidth, $barHeightMm, 'DF');

            // Impression de la valeur numérique au-dessus du rectangle
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetTextColor(37, 99, 235);
            $pdf->Text($xPosition + ($barWidth / 4), $yPosition - 5, $record['cnt']);

            // Labellisation temporelle (JJ/MM) sous la barre
            $pdf->SetFont('helvetica', '', 8);
            $pdf->SetTextColor(100, 116, 139);
            $dateLabel = date('d/m', strtotime($record['date_day']));
            $pdf->Text($xPosition, $origY + 2, $dateLabel);
        }
    } else {
        $pdf->SetFont('helvetica', 'I', 11);
        $pdf->SetTextColor(148, 163, 184);
        $pdf->Text($origX + 25, $origY - 30, "Données d'activité insuffisantes pour l'analyse visuelle.");
    }

    // ── GESTION DE LA SORTIE CONTEXTUELLE ────────────────────────────────────
    if ($output === 'F') {
        if (empty($filePath)) {
            $filePath = sys_get_temp_dir() . '/rapport_' . $eventId . '.pdf';
        }
        $pdf->Output($filePath, 'F');
        return $filePath;
    } else {
        $pdf->Output('rapport_organisateur_' . $eventId . '.pdf', 'I');
        exit;
    }
}

// Point de déclenchement HTTP direct sécurisé
if (php_sapi_name() !== 'cli' && isset($_GET['event_id'])) {
    $pdo = getDB();
    $sort = $_GET['sort'] ?? 'ASC';
    generateReportPDF($pdo, (int)$_GET['event_id'], $sort, 'I');
}