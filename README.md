# Secret Santa
 
## Lancer
 
Il faut PHP 7 ou plus. Dans un terminal, dans le dossier du fichier :
 
```bash
php -S localhost:8000 secret-santa.php
```
 
Ouvrir ensuite http://localhost:8000 dans le navigateur.
Pour arrêter : `Ctrl+C` dans le terminal.
 
## Utiliser
 
1. Ajouter ou supprimer les participants.
2. Ajouter les exclusions : un groupe par ligne, noms séparés par des virgules (ex. `User1, User2`). Les gens d'un même groupe ne s'offrent rien entre eux (couple, famille…).
3. **Tester le tirage** : affiche qui offre à qui. Aucun fichier n'est créé.
4. **Générer le ZIP** : fait le tirage et télécharge `secret-santa.zip`, avec un fichier `.txt` par participant.
 
## À savoir
 
- Le test et la génération font chacun un tirage différent.
- La liste est mémorisée dans le navigateur. Les valeurs de départ sont en haut de `secret-santa.php`.
- Message « Impossible de créer un tirage valide » : il y a trop d'exclusions. En enlever ou ajouter des participants.
 
