# Meetly

Meetly est une application web de jumelage selon les intérêts, destinée aux étudiants et au personnel du Collège La Cité. Elle permet de créer un profil, de choisir ses intérêts et de rencontrer des personnes qui partagent les mêmes passions.

## Fonctionnalités

### Compte et profil
- **Inscription** avec un courriel au format `numeroetudiant@collegelacite.ca`
- **Connexion et déconnexion**, avec l'option « Se souvenir de moi »
- **Réinitialisation du mot de passe**
- **Choix des intérêts** après l'inscription
- **Profil** modifiable : nom, prénom, photo, bio, visibilité, type de connexion recherché, mode sombre et langue

### Rencontres
- **Swipe** : liker ou passer un profil, avec création de matchs
- **Tableau de bord** : historique des swipes, avec possibilité d'annuler un swipe
- **Messagerie** : discussions entre utilisateurs, avec demandes de conversation à accepter ou refuser

### Groupes
- Créer, modifier et supprimer un groupe
- Rejoindre ou quitter un groupe, et inviter des utilisateurs
- Messages de groupe
- Gestion des membres : exclure, promouvoir ou rétrograder

### Événements
- Créer, modifier, annuler et supprimer un événement
- Demander à participer ou annuler sa participation
- Accepter ou refuser les demandes des participants

### Sécurité et modération
- **Signaler** un profil
- **Bloquer** et débloquer un utilisateur

### Administration
- Tableau de bord administrateur
- Gestion des utilisateurs : modifier, suspendre (liste noire) ou supprimer
- Traitement des profils signalés
- Gestion des intérêts, des groupes et des événements

## Technologies utilisées

- PHP et le framework **Laravel**
- Base de données **SQLite**
- **Vite** pour les ressources du front-end (CSS et JavaScript)
- **Composer** et **npm** pour les dépendances
- **Git** et **GitHub** pour le suivi du projet
- **Jira** (méthode Scrum) pour la gestion du projet

## Installation

### Prérequis

- PHP 8.2 ou plus récent
- Composer
- Node.js et npm
- Git

### Étapes

1. Cloner le dépôt :
   ```bash
   git clone https://github.com/souk-a/Meetly.git
   cd Meetly
   ```

2. Installer les dépendances :
   ```bash
   composer install
   npm install
   ```

3. Créer le fichier de configuration :
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Sur Windows (PowerShell), utiliser `copy .env.example .env`.

4. Créer la base de données SQLite (si le fichier `database/database.sqlite` n'existe pas) :
   ```bash
   New-Item database/database.sqlite
   ```
   Sur Mac ou Linux : `touch database/database.sqlite`.

5. Créer les tables et ajouter les données de départ (intérêts et utilisateurs) :
   ```bash
   php artisan migrate --seed
   ```

## Exécution

Ouvrir deux terminaux dans le dossier du projet.

Terminal 1, le serveur Laravel :
```bash
php artisan serve
```

Terminal 2, les ressources du front-end :
```bash
npm run dev
```

Ouvrir ensuite l'adresse **http://127.0.0.1:8000** dans le navigateur.

## Structure du projet

- `app/Http/Controllers/` : les contrôleurs (authentification, profil, intérêts, etc.)
- `app/Models/` : les modèles (User, Interet, etc.)
- `resources/views/` : les pages affichées
- `routes/web.php` : les routes de l'application
- `database/migrations/` et `database/seeders/` : la structure et les données de départ de la base

## Auteures

- Soukaina Laajil
- Yassmine Satea

Projet réalisé dans le cadre d'un cours au Collège La Cité.