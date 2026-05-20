<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║   EventHub Pro — mail/SendConfirmation.php                   ║
 * ║   Confirmation d'inscription & Journalisation des pannes     ║
 * ║   ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ CORRIGÉ & COMPLÉTÉ — Partie 2.1
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/db.php';

/**
 * Envoie un e-mail de confirmation HTML à l'inscrit et logue les échecs.
 *
 * @param PDO    $pdo
 * @param array  $registration Données de l'inscription (name, email, token)
 * @param array  $event        Données de l'événement (title, event_date, location)
 * @return bool True si envoyé, false sinon.
 */
function sendConfirmationEmail(PDO $pdo, array $registration, array $event): bool
{
    $mail = new PHPMailer(true);

    try {
        // Configuration du serveur SMTP (Paramètres par défaut à adapter)
        $mail->isSMTP();
        $mail->Host       = 'smtp.mailtrap.io'; 
        $mail->SMTPAuth   = true;
        $mail->Username   = 'votre_username_smtp';
        $mail->Password   = 'votre_password_smtp';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        // Destinataires
        $mail->setFrom('noreply@eventhub.ma', 'EventHub Pro');
        $mail->addAddress($registration['email'], $registration['name']);

        // Chargement du template HTML fourni
        $templatePath = __DIR__ . '/templates/confirmation.html';
        if (!file_exists($templatePath)) {
            throw new Exception("Le template HTML de confirmation est introuvable.");
        }
        $htmlContent = file_get_contents($templatePath);

        // Génération du lien de désinscription absolue
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? "https://" : "http://";
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $unsubscribeUrl = $protocol . $host . "/events/unsubscribe.php?token=" . $registration['token'];

        // Injection dynamique des données (Méthode de substitution de chaînes)
        $placeholders = [
            '{{PARTICIPANT_NAME}}'  => htmlspecialchars($registration['name']),
            '{{EVENT_TITLE}}'      => htmlspecialchars($event['title']),
            '{{EVENT_DATE}}'       => date('d/m/Y à H:i', strtotime($event['event_date'])),
            '{{EVENT_LOCATION}}'   => htmlspecialchars($event['location']),
            '{{UNSUBSCRIBE_URL}}'  => $unsubscribeUrl
        ];
        $htmlBody = str_replace(array_keys($placeholders), array_values($placeholders), $htmlContent);

        // Définition du contenu de l'e-mail
        $mail->isHTML(true);
        $mail->Subject = "Confirmation d'inscription : " . $event['title'];
        $mail->Body    = $htmlBody;
        $mail->AltBody = "Bonjour " . $registration['name'] . ", votre inscription à l'événement " . $event['title'] . " est confirmée.";

        return $mail->send();

    } catch (Exception $e) {
        // ✅ GESTION DES EXCEPTIONS ET LOG EN BASE DE DONNÉES (Exigence 2.1)
        try {
            $stmtLog = $pdo->prepare("
                INSERT INTO email_logs (recipient, subject, error_message) 
                VALUES (:recipient, :subject, :error_message)
            ");
            $stmtLog->execute([
                ':recipient'     => $registration['email'],
                ':subject'       => "Confirmation d'inscription : " . $event['title'],
                ':error_message' => $e->getMessage() . " (PHPMailer Info: " . $mail->ErrorInfo . ")"
            ]);
        } catch (PDOException $dbEx) {
            // Repli système si la base de données est également inaccessible
            error_log("Échec écriture log BDD: " . $dbEx->getMessage());
        }
        return false;
    }
}