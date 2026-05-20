// Sélectionne ton formulaire
const form = document.getElementById('form-inscription');

form.addEventListener('submit', function(e) {
    e.preventDefault(); // Empêche le rechargement de la page

    // Préparation des données du formulaire
    const formData = new FormData(form);

    // Envoi des données vers ton script de traitement PHP
    fetch('events/register.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json()) // On s'attend à une réponse JSON de ton PHP
    .then(data => {
        if (data.success) {
            // 1. Succès : Affiche une petite notification ou alerte
            alert("Inscription réussie ! Votre ticket va s'ouvrir.");

            // 2. Ouverture automatique du ticket PDF dans un nouvel onglet
            window.open('pdf/ticket.php', '_blank');

            // 3. (Optionnel) Mise à jour du compteur sans recharger
            const compteur = document.getElementById('places-compteur');
            if (compteur) {
                // Ici, tu mets à jour le texte selon ce que ton PHP renvoie
                compteur.innerText = data.nouvelles_places + " places restantes";
            }
        } else {
            // En cas d'erreur côté serveur
            alert("Erreur : " + data.message);
        }
    })
    .catch(error => {
        console.error('Erreur lors de la requête :', error);
        alert("Une erreur technique est survenue.");
    });
});