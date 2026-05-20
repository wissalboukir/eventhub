<?php
// events/register.php

// 1. Inclusions de sécurité et configuration (On remonte d'un niveau avec /../)
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/mailer.php';

// 2. Inclusion de tes classes de messagerie dédiées
require_once __DIR__ . '/../mail/SendConfirmation.php'; 
require_once __DIR__ . '/../mail/AlertMailer.php';

// 3. Inclusion du moteur TCPDF pour la brique billet
require_once __DIR__ . '/../TCPDF-6.2.26/tcpdf.php';

// --- [ LOGIQUE D'INSCRIPTION EN BD ET CALCUL DU SEUIL ] ---
// (Ici, ton code récupère les données POST, fait le INSERT PDO, et calcule le %)
$inscrit_reussi = true; // Simulé pour l'exemple
$capacity_pct = 80;    // Exemple de seuil atteint
$user_email = $_POST['email'] ?? 'wissalboukir9@gmail.com';
$user_name = $_POST['name'] ?? 'wissal boukir';

if ($inscrit_reussi) {
    
    try {
        // --- ÉTAPE A : GÉNÉRATION DU TICKET PDF EN MÉMOIRE ---
        $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
        $pdf->SetCreator('EventHub Pro');
        $pdf->SetTitle('Votre Ticket DevFest 2025');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();
        
        // Contenu HTML du ticket (À adapter avec ton design de la Partie 3)
        $html_ticket = "
            <div style='text-align:center; border:2px dashed #4F46E5; padding:20px;'>
                <h1>BILLET OFFICIEL</h1>
                <h2>DevFest Marrakech 2025</h2>
                <p>Nom : <strong>" . htmlspecialchars($user_name) . "</strong></p>
                <p>Email : " . htmlspecialchars($user_email) . "</p>
                <p>Lieu : ENSA Marrakech</p>
            </div>";
        $pdf->writeHTML($html_ticket, true, false, true, false, '');
        
        // On récupère le flux binaire brut du PDF grâce au paramètre 'S'
        $pdf_buffer = $pdf->Output('ticket_devfest.pdf', 'S');


        // --- ÉTAPE B : ENVOI DU MAIL VIA TON COMPOSANT DE LA PARTIE 2 ---
        // On instancie ton gestionnaire PHPMailer (configuré dans config/mailer.php ou mail/SendConfirmation.php)
        // Supposons que tu utilises directement PHPMailer ici :
        $mail = getMailerInstance(); // Ou instanciation directe selon tes choix de la partie 2
        
        $mail->addAddress($user_email, $user_name);
        $mail->isHTML(true);
        $mail->Subject = "Confirmation d'inscription - DevFest Marrakech 2025";
        $mail->Body    = "Bonjour " . htmlspecialchars($user_name) . ",<br><br>Votre inscription est validée ! Veuillez trouver votre ticket joint en pièce jointe.";
        
        // Injection de la pièce jointe directement depuis la mémoire tampon
        $mail->addStringAttachment($pdf_buffer, 'Ticket_DevFest_2025.pdf', 'base64', 'application/pdf');
        
        $mail->send();


        // --- ÉTAPE C : VÉRIFICATION DU SEUIL DE RECOUVREMENT (80%) ---
        if ($capacity_pct >= 80) {
            // Instanciation de ton composant d'alerte (Partie 5.1 - Étape 3)
            // ex: AlertMailer::sendManagerAlert($pdf_report_buffer);
        }

        // Tout s'est bien passé -> Envoi de la réponse JSON au script app.js
        echo json_encode([
            'success' => true,
            'message' => 'Inscription réussie et ticket envoyé.',
            'capacity_pct' => $capacity_pct
        ]);

    } catch (Exception $e) {
        // Si PHPMailer ou TCPDF échoue, on capture l'erreur pour ne pas casser le JSON
        echo json_encode([
            'success' => true, // On laisse true pour l'UX mais on notifie le log
            'error_mail' => $e->getMessage(),
            'message' => 'Inscription validée en BD, mais échec de l envoi du ticket.'
        ]);
    }
}
// À la fin de events/register.php
echo json_encode([
    'success' => true, 
    'message' => 'Inscription enregistrée',
    'nouvelles_places' => 37
]);
exit;