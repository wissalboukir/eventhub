# 📝 CAHIER DE TEST BOUT-EN-BOUT — EVENTHUB PRO

**Établi par :** Wissal Boukir  
**Filière :** Génie Informatique (ENSA Marrakech)  
**Module :** Examen PHP Avancé & JavaScript (Partie 5.1)

---

## 🛠️ PRÉREQUIS & CONFIGURATION DE L'ENVIRONNEMENT DE TEST

- **Base de données :** MySQL (Tables `events`, `registrations`).
- **Serveur de Mail :** Mailhog / Mailtrap (Capture locale de tous les flux SMTP).
- **État initial :** L'utilisateur de test `organisateur@ensa.ma` est connecté avec le rôle `organizer`.

---

## 🚀 DÉROULEMENT DU SCÉNARIO DE TEST BOUT-EN-BOUT

### Étape 1 : Création de l'Événement Pilote

- **Action :** L'organisateur soumet le formulaire de création d'événement via `admin/create_event.php`.
  - _Données saisies :_ Titre = `"DevFest Marrakech 2026"`, Capacité = `5`, Catégorie = `"Tech"`.
- **Traces Techniques & Vérifications :**
  1. **Base de données :** Exécution d'une requête `INSERT INTO events`. L'événement est créé avec l'ID unique `#42` (exemple).
  2. **Vérification BD :** `SELECT capacity FROM events WHERE id = 42;` retourne bien `5`.
  3. **Flux Email :** Mailhog intercepte un email de confirmation envoyé à l'organisateur (`"Votre événement DevFest Marrakech 2026 a été publié avec succès"`).

---

### Étape 2 : Inscriptions Initiales (Montée en charge progressive)

- **Action :** 3 utilisateurs distincts s'inscrivent successivement à l'événement `#42` depuis l'interface publique.
- **Traces Techniques & Vérifications :**
  - À chaque clic sur `"S'inscrire"`, une requête `POST` est émise vers `events/register.php`.
  - **Base de données :** 3 lignes sont insérées dans `registrations` avec les IDs d'utilisateurs correspondants.
  - **Interface Graphique (DOM) :** La fonction JS `registerToEvent` intercepte la réponse JSON (`success: true`). Sans rechargement de page, la jauge passe successivement à **20%**, **40%**, puis **60%**.
  - **Flux Email :** 3 emails contenant les billets uniques (QR code ou lien) sont envoyés aux boîtes des participants.

---

### Étape 3 : Déclenchement du Seuil Critique de Capacité (80%)

- **Action :** Un 4ème utilisateur soumet son inscription. Le nombre d'inscrits atteint `4 / 5` (soit exactement **80%** de la capacité maximale).
- **Traces Techniques & Vérifications :**
  1. Le script PHP `events/register.php` calcule le ratio : $$(4 / 5) \times 100 = 80\%$$
  2. La condition métier `if ($fill_pct >= 80)` passe à `true`.
  3. **Génération PDF :** Le script instancie la classe FPDF/TCPDF, génère à la volée le bilan de l'événement et y injecte le flux binaire.
  4. **Flux Email :** Le serveur SMTP envoie une alerte prioritaire à l'organisateur avec l'objet : `"[ALERTE 80%] Remplissage imminent - DevFest Marrakech 2026"`. Le fichier `rapport_patron.pdf` est physiquement **joint au mail** (capturé et vérifié dans Mailhog).
  5. **Retour JSON :** L'API répond au front-end avec l'attribut `'alert_sent' => true`. Un message Toast bleu/info apparaît sur l'écran.

---

### Étape 4 : Saturation Totale de l'Événement (100%)

- **Action :** Un 5ème et dernier utilisateur s'inscrit.
- **Traces Techniques & Vérifications :**
  1. Le script PHP valide l'inscription en BD. Le compteur passe à `5 / 5` (**100%**).
  2. **Payload de réponse JSON :** L'API renvoie le statut suivant :
     ```json
     { "success": true, "is_full": true, "capacity_pct": 100 }
     ```
