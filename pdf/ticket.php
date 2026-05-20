<?php
// ============================================================================
// 1. INITIALISATION ET CHARGEMENT DE TCPDF
// ============================================================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Vérification de sécurité : on s'assure que l'utilisateur est connecté
if (!isset($_SESSION['user_email'])) {
    die("Accès interdit. Veuillez vous connecter d'abord.");
}

// Inclusion de la bibliothèque TCPDF d'après ton arborescence (dossier pdf/)
require_once __DIR__ . '/../TCPDF-6.2.26/tcpdf.php';

// Récupération des données dynamiques (Session ou fallback)
$nom_etudiant = isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'Étudiant Inconnu';
$email_etudiant = $_SESSION['user_email'];
$nom_evenement = "DevFest Marrakech — PHP & MVC Day"; // Exemple d'événement
$date_evenement = "20 Septembre 2026";
$lieu_evenement = "Amphi Central — ENSA Marrakech";
$ticket_numero = "EVH-" . strtoupper(substr(md5($email_etudiant . time()), 0, 8));

// ============================================================================
// 2. CONFIGURATION DU DOCUMENT PDF
// ============================================================================
// Création d'une instance TCPDF (Orientation 'P' = Portrait, Unité 'mm', Format 'A4')
$pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);

// Supprimer les en-têtes et pieds de page par défaut de TCPDF
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);

// Définir les marges (gauche, haut, droite)
$pdf->setMargins(15, 15, 15);
$pdf->setAutoPageBreak(true, 15);

// Ajouter une page
$pdf->AddPage();

// ============================================================================
// 3. DESIGN ET CONTENU DU TICKET (Format HTML pour TCPDF)
// ============================================================================
// Style CSS intégré pour donner un aspect moderne de "Badge / Ticket"
$html = '
<style>
    .ticket-container {
        border: 2px dashed #4f46e5;
        background-color: #f8fafc;
        padding: 20px;
        border-radius: 10px;
    }
    .header {
        text-align: center;
        background-color: #1e1b4b;
        color: #ffffff;
        padding: 15px;
    }
    .title {
        font-size: 22px;
        font-weight: bold;
    }
    .subtitle {
        font-size: 11px;
        color: #a5b4fc;
    }
    .content {
        padding: 20px;
        font-size: 12px;
        color: #334155;
    }
    .label {
        font-weight: bold;
        color: #4f46e5;
    }
    .footer {
        text-align: center;
        font-size: 10px;
        color: #64748b;
        border-top: 1px solid #e2e8f0;
        padding-top: 10px;
    }
</style>

<div class="ticket-container">
    <div class="header">
        <span class="title">🚀 EVENTHUB PRO</span><br/>
        <span class="subtitle">Département Génie Informatique — ENSA Marrakech</span>
    </div>
    
    <br/><br/>
    
    <div class="content">
        <h3>🎟️ BILLET D\'ENTRÉE OFFICIEL</h3>
        <p><span class="label">Numéro du Ticket :</span> ' . $ticket_numero . '</p>
        <p><span class="label">Événement :</span> <strong>' . $nom_evenement . '</strong></p>
        <p><span class="label">Date & Heure :</span> ' . $date_evenement . '</p>
        <p><span class="label">Lieu :</span> ' . $lieu_evenement . '</p>
        
        <hr/>
        
        <p><h3>👤 INFORMATIONS PARTICIPANT</h3></p>
        <p><span class="label">Nom de l\'étudiant :</span> ' . htmlspecialchars($nom_etudiant) . '</p>
        <p><span class="label">Email certifié :</span> ' . htmlspecialchars($email_etudiant) . '</p>
    </div>
    
    <br/><br/>
    
    <div class="footer">
        Presentez ce ticket sur votre smartphone à l\'entrée de l\'amphi.<br/>
        Plateforme d\'examen développée via Google Cloud Console API.
    </div>
</div>
';

// Écriture du bloc HTML dans le PDF
$pdf->writeHTML($html, true, false, true, false, '');

// ============================================================================
// 4. ACTION DE SORTIE (Téléchargement ou Affichage)
// ============================================================================
// 'I' permet d'afficher le PDF directement dans le navigateur de ton prof
$pdf->Output('ticket_' . $ticket_numero . '.pdf', 'I');
exit;