<?php
/**
 * ╔══════════════════════════════════════════════════════════════╗
 * ║   EventHub Pro — mail/AlertMailer.php                        ║
 * ║   Envoi d'Alerte Capacité & Pièce Jointe PDF                 ║
 * ║   ENSA Marrakech — Examen PHP Avancé                         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * STATUT : ✅ CORRIGÉ & COMPLÉTÉ — Partie 2.2
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../pdf/report.php';

class AlertMailer {
    /**
     * Envoie une alerte automatique par e-mail à l'organisateur avec le rapport PDF attaché.
     *
     * @param PDO   $pdo
     * @param array $event Données complètes de l'événement cible
     * @return bool
     */
    public static function sendCapacityAlert(PDO $pdo, array $event): bool {
        // Génération en arrière-plan du rapport PDF sous forme de fichier temporaire sur le serveur
        $tempPdfPath = sys_get_temp_dir() . '/rapport_seuil_80_' . $event['id'] . '.pdf';
        
        // Appel de la fonction de la Partie 3.2 en mode 'F' (Save to file)
        generateReportPDF($pdo, $event['id'], 'F', $tempPdfPath);

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host       = 'smtp.mailtrap.io';
            $mail->SMTPAuth   = true;
            $mail->Username   = 'votre_username_smtp';
            $mail->Password   = 'votre_password_smtp';
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = 587;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom('alertes@eventhub.ma', 'EventHub Pro Monitoring');
            $mail->addAddress($event['organizer_email']);

            // ✅ ATTACHEMENT DU PDF GÉNÉRÉ (Exigence 2.2)
            if (file_exists($tempPdfPath)) {
                $mail->addAttachment($tempPdfPath, 'Rapport_Gestion_Seuil_80.pdf');
            }

            $mail->isHTML(true);
            $mail->Subject = "⚠️ Seuil Critique Atteint (80%) : " . $event['title'];
            
            $mail->Body = "
                <div style='font-family: Helvetica, Arial, sans-serif; line-height: 1.5; color: #334155;'>
                    <h2 style='color: #ea580c;'>Seuil de Capacité Majeur Atteint (80%+)</h2>
                    <p>Bonjour,</p>
                    <p>Le système automatisé d'analyse d'<b>EventHub Pro</b> vous informe que votre événement 
                    <strong>" . htmlspecialchars($event['title']) . "</strong> a atteint ou dépassé les 80% de sa capacité d'accueil maximale.</p>
                    <p>Veuillez prendre connaissance des documents d'analyse ci-joints pour ajuster vos mesures logistiques.</p>
                    <br>
                    <div style='background-color: #f8fafc; padding: 12px; border-left: 4px solid #ea580c;'>
                        <strong>Statut de l'événement :</strong> Remplissage critique. Rapport nominatif de gestion annexé à ce courriel.
                    </div>
                </div>";

            $mail->send();

            // Nettoyage immédiat de la mémoire tampon disque après expédition
            if (file_exists($tempPdfPath)) {
                unlink($tempPdfPath);
            }
            return true;

        } catch (Exception $e) {
            if (file_exists($tempPdfPath)) {
                unlink($tempPdfPath);
            }
            return false;
        }
    }
}