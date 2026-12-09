# Déploiement sur un VPS

Ce document suppose un VPS Ubuntu neuf, un nom de domaine déjà possédé, et
aucune expérience préalable de l'administration d'un serveur.

---

## 1. Ce qui tourne, et pourquoi le cron système est presque vide

C'est le point qui déroute en venant d'un hébergement mutualisé. Là-bas, tout
se déclare dans un panneau. Ici, **huit conteneurs tournent en permanence** et
se relancent seuls.

| Conteneur | Ce qu'il fait | Sans lui |
|---|---|---|
| `app` | PHP, répond aux pages | Rien ne s'affiche |
| `web` | nginx, TLS, et le proxy des WebSockets | Rien ne s'affiche |
| `queue` | **Tous les appels à l'API partent d'ici** | Les tours ne se résolvent jamais |
| `scheduler` | Le planificateur de Laravel | Les tours expirés restent bloqués, l'audio s'accumule |
| `reverb` | WebSockets | Pas de narration en direct, ni dés, ni statut |
| `mysql` | La base | Rien ne fonctionne |
| `redis` | Files, cache, sessions | Rien ne fonctionne |
| `tts` | La voix du MJ | Le navigateur lit à sa place |

Trois conséquences qui répondent aux questions qu'on se pose en arrivant :

**Les jobs.** Il n'y a rien à installer, ni superviseur, ni service systemd.
Le conteneur `queue` exécute `queue:work` en continu, et `restart:
unless-stopped` le remonte s'il meurt ou si la machine redémarre.

**Les crons.** Le conteneur `scheduler` exécute `schedule:work`, qui se
réveille tout seul chaque minute et déclenche ce que décrit
`routes/console.php`. **Vous n'avez rien à déclarer dans le cron de la
machine pour le jeu lui-même.** Deux tâches d'administration y vont quand
même, et seulement deux : le certificat et la sauvegarde (section 8).

**Reverb.** Le navigateur ne s'y connecte plus directement comme en
développement. Une page servie en `https` ne peut pas ouvrir une socket en
clair, le navigateur refuse le contenu mixte. nginx relaie donc `/app` vers
Reverb sur le port 443, en `wss`. Un seul nom de domaine, un seul port
ouvert, un seul certificat.

---

## 2. Avant de commencer

Il vous faut l'adresse IPv4 du VPS, lisible dans l'espace client OVH, et un
domaine dont vous gérez la zone DNS.

Vous n'avez **pas** besoin d'acheter un domaine pour le VPS : un sous-domaine
d'un domaine existant convient, ne coûte rien, et n'affecte pas le site qui
tourne déjà sur votre hébergement mutualisé.

---

## 3. Le DNS, à faire en premier

La propagation prend du temps, et le certificat en dépend. Autant lancer
cette étape avant tout le reste.

Dans l'espace client OVH : **Web Cloud → Noms de domaine → votre domaine →
Zone DNS → Ajouter une entrée**.

| Champ | Valeur |
|---|---|
| Type | `A` |
| Sous-domaine | `jdr` |
| Cible | l'IPv4 du VPS |

Ajoutez une entrée `AAAA` vers l'IPv6 si vous voulez faire les choses
proprement. Ne touchez ni à `@` ni à `www` : votre site actuel continue de
fonctionner.

Vérifiez depuis votre machine, et attendez que ça réponde avant de demander
un certificat :

```sh
dig +short jdr.mondomaine.fr
```

---

## 4. Première connexion et durcissement

**Il n'y a pas de mot de passe à inventer ici.** OVH installe la clé publique
choisie à la commande, et c'est elle qui ouvre la porte. Si rien ne vous a été
demandé à la commande, le mot de passe de `root` vous a été envoyé par
courriel ; sinon, réinstallez le VPS depuis l'espace client, le formulaire
réclame alors une clé.

```sh
ssh ubuntu@IP_DU_VPS      # ou root@, selon ce que vous avez choisi à la commande
```

Le compte peut arriver avec un mot de passe **expiré** : le système réclame
alors d'en choisir un nouveau avant d'ouvrir le shell. C'est normal, cela ne
dit rien d'une erreur de votre part.

Mettez le système à jour, puis créez votre compte si vous êtes arrivé en
`root` :

```sh
sudo apt update && sudo apt upgrade -y

# Seulement si vous etes connecte en root :
adduser cedric
usermod -aG sudo cedric
rsync --archive --chown=cedric:cedric ~/.ssh /home/cedric
```

**Posez votre seconde clé avant de durcir quoi que ce soit.** Celle d'OVH vit
sur une seule machine ; si vous déployez depuis une autre, par exemple un WSL
alors que la commande a été passée depuis Git Bash, vous vous retrouveriez
avec un seul accès au monde.

```sh
echo 'ssh-ed25519 AAAA... vous@votre-machine' >> ~/.ssh/authorized_keys
chmod 700 ~/.ssh && chmod 600 ~/.ssh/authorized_keys
```

Coupez l'authentification par mot de passe. **Ne faites cela qu'après avoir
vérifié, depuis un second terminal, que votre clé fonctionne.** Se tromper
ici vous enferme dehors, et il faut alors passer par la console KVM d'OVH.

Un piège, et il ne se voit pas : sur les images cloud d'Ubuntu, un fichier de
`/etc/ssh/sshd_config.d/` **écrase** le fichier principal, et c'est la
première valeur lue qui gagne. Modifier `/etc/ssh/sshd_config` comme le ferait
un réflexe ne changerait rien, en vous laissant croire le contraire. Regardez
d'abord qui parle :

```sh
sudo grep -ri '^[[:space:]]*PasswordAuthentication' /etc/ssh/sshd_config /etc/ssh/sshd_config.d/
```

Corrigez le fichier qui a répondu, pas un autre. Sur une image OVH c'est
`50-cloud-init.conf` :

```sh
sudo sed -i 's/^PasswordAuthentication.*/PasswordAuthentication no/' /etc/ssh/sshd_config.d/50-cloud-init.conf
sudo sed -i 's/^#*PermitRootLogin.*/PermitRootLogin no/' /etc/ssh/sshd_config
```

Contrôlez ce que `sshd` retient **vraiment**, avant de le redémarrer. C'est le
seul contrôle qui vaille : il lit la configuration assemblée, pas un fichier.

```sh
sudo sshd -t && sudo sshd -T | grep -iE 'passwordauthentication|permitrootlogin'
# attendu : permitrootlogin no / passwordauthentication no
sudo systemctl restart ssh
```

Le pare-feu. Ouvrez SSH **avant** d'activer, sinon la connexion tombe :

```sh
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
```

Ne touchez pas au pare-feu réseau d'OVH dans un premier temps : il agit
*avant* la machine, et une règle maladroite se corrige uniquement depuis la
console KVM.

---

## 5. Docker

```sh
curl -fsSL https://get.docker.com | sudo sh
sudo usermod -aG docker $USER
```

Déconnectez-vous et reconnectez-vous pour que l'appartenance au groupe
prenne effet, puis vérifiez :

```sh
docker compose version
```

---

## 6. Le projet

```sh
sudo mkdir -p /srv && sudo chown $USER:$USER /srv
git clone https://github.com/Cedric331/jdr.git /srv/jdr
cd /srv/jdr
cp .env.prod.example .env
```

Fabriquez les trois secrets. Ne les inventez pas à la main :

```sh
# Clé applicative
docker run --rm jdr-php:8.4-prod php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;" 2>/dev/null \
  || openssl rand -base64 32 | sed 's/^/base64:/'

# Mots de passe et secrets, un par appel
openssl rand -hex 24
```

Éditez `.env` et renseignez au minimum :

| Variable | Remarque |
|---|---|
| `APP_KEY` | la valeur `base64:...` ci-dessus |
| `APP_URL` | `https://jdr.mondomaine.fr` |
| `JDR_DOMAINE` | `jdr.mondomaine.fr`, sans `https://` |
| `CERTBOT_EMAIL` | Let's Encrypt y prévient si un renouvellement échoue |
| `DB_PASSWORD`, `DB_ROOT_PASSWORD` | deux valeurs distinctes |
| `REVERB_APP_KEY`, `REVERB_APP_SECRET` | deux valeurs distinctes |
| `ANTHROPIC_API_KEY` | votre clé de jeu |

> **`REVERB_APP_KEY` et `JDR_DOMAINE` sont figés dans le JavaScript à la
> construction**, pas lus au démarrage. Les changer impose un
> `make prod-build`, pas seulement un redémarrage. C'est la panne la plus
> pénible du lot : tout s'affiche, mais plus rien n'arrive en direct, et
> aucune erreur n'apparaît.

---

## 7. Premier démarrage

L'image d'OVH n'embarque pas `make`, dont dépend tout ce qui suit :

```sh
command -v make || sudo apt install -y make
```

Dans l'ordre. Le certificat vient avant le reste parce que nginx refuse de
démarrer sans lui.

```sh
make prod-build          # compte 5 a 10 minutes la premiere fois
make prod-cert           # certificat TLS, une seule fois
make prod-up
make prod-migrate        # structure de la base
make prod-seed           # modeles d'IA, tarifs, regles du jeu
make prod-admin          # votre compte, il n'en existe aucun
make prod-cache
```

`make prod-seed` n'est pas facultatif : sans lui, la table `ai_models` est
vide, aucune règle n'est chargée, et la première partie échoue au premier
appel.

`make prod-admin` non plus. **L'inscription est fermée**, on n'entre que par
un lien d'invitation, et une invitation se fabrique depuis un compte. En
production le seeder ne crée aucun compte d'amorçage, à juste titre : un
identifiant par défaut sur une machine joignable depuis Internet est une
porte ouverte. La commande demande nom, adresse et mot de passe, sans rien
afficher à la frappe.

`make prod-cert` pose un certificat auto-signé jetable, démarre nginx,
obtient le vrai certificat auprès de Let's Encrypt, puis recharge. Si cette
étape échoue, c'est presque toujours que le DNS ne pointe pas encore sur la
machine : vérifiez la section 3 et recommencez.

Le site répond sur `https://jdr.mondomaine.fr`, l'administration sur
`/admin`.

---

## 8. Les deux seules tâches du cron système

Tout le reste est dans le `scheduler`. Ces deux-là ont besoin de Docker
lui-même, donc elles vivent en dehors.

```sh
crontab -e
```

```cron
# Renouvellement du certificat. Certbot ne fait rien tant que l'echeance est
# loin : l'appeler tous les jours ne coute rien.
15 3 * * * cd /srv/jdr && ./docker/certificat.sh renouveler >> /var/log/jdr-cert.log 2>&1

# Sauvegarde de la base, EN PLUS de l'instantane OVH, jamais a sa place.
30 4 * * * cd /srv/jdr && ./docker/sauvegarder.sh >> /var/log/jdr-sauvegarde.log 2>&1
```

Rendez les journaux inscriptibles une fois pour toutes :

```sh
sudo touch /var/log/jdr-cert.log /var/log/jdr-sauvegarde.log
sudo chown $USER /var/log/jdr-cert.log /var/log/jdr-sauvegarde.log
```

**Vérifiez la première sauvegarde à la main**, le jour même. Une sauvegarde
qu'on n'a jamais vue réussir n'est pas une sauvegarde :

```sh
make prod-sauvegarde
ls -lh sauvegardes/
```

---

## 8 bis. Le courrier sortant, obligatoire depuis l'inscription publique

**En `MAIL_MAILER=log`, rien ne part.** Les courriels sont écrits dans le
journal au lieu d'être envoyés : « mot de passe oublié » annonce un lien
envoyé que personne ne recevra, et c'est le genre de panne qu'on ne
découvre qu'au premier joueur qui se plaint. Constaté en production le
6 décembre 2026. Depuis le 9 décembre, la porte publique envoie en plus un
courriel de **vérification d'adresse** à chaque compte neuf : le transport
SMTP n'est plus une option, et `.env.prod.example` part désormais sur
`smtp` avec des identifiants à remplir. Le fournisseur retenu devient un
sous-traitant : l'inscrire dans `docs/registre-des-traitements.md` (§ 5).

Il faut un transport SMTP. Deux options raisonnables :

- **Le SMTP d'un plan e-mail OVH** (inclus avec beaucoup de domaines) :
  créer une adresse (`jdr@votre-domaine.fr`), puis
  `MAIL_HOST=ssl0.ovh.net`, `MAIL_PORT=465`, `MAIL_ENCRYPTION=ssl`,
  l'adresse en `MAIL_USERNAME` et `MAIL_FROM_ADDRESS`, son mot de passe en
  `MAIL_PASSWORD`.
- **Un service transactionnel** (Resend, Mailgun, Brevo…) : gratuit au
  volume d'un jeu entre amis, meilleure délivrabilité, demande de vérifier
  le domaine (deux entrées DNS) puis fournit des identifiants SMTP.

Dans les deux cas :

```sh
# Editer le .env : MAIL_MAILER=smtp + les identifiants ci-dessus,
# et MAIL_FROM_ADDRESS avec une adresse du domaine.
make prod-cache          # la configuration est en cache, il faut la refaire
docker compose -f compose.prod.yaml exec app \
    php artisan jdr:courrier-essai votre-adresse@exemple.fr
```

La commande refuse poliment si le transport est encore `log`, et dit par
quel transport l'essai est parti. Vérifiez la boîte, dossier indésirable
compris : tant que l'essai n'est pas reçu, considérez la récupération de
mot de passe comme cassée.

---

## 9. Au quotidien

```sh
make prod-deploy      # recupere, reconstruit, migre, recache, redemarre
make prod-logs        # suit les journaux
make prod-shell       # shell dans le conteneur applicatif
make prod-sauvegarde  # sauvegarde immediate
```

Restaurer une sauvegarde, en sachant que **cela écrase la base en place** :

```sh
gunzip -c sauvegardes/jdr-2026-12-01-0430.sql.gz \
  | docker compose -f compose.prod.yaml exec -T -e MYSQL_PWD="$DB_PASSWORD" mysql \
      mysql -ujdr jdr
```

Copiez les sauvegardes **hors de la machine** de temps en temps. Une
sauvegarde qui vit sur le disque qu'elle protège ne protège de rien :

```sh
# Depuis votre poste
rsync -av cedric@IP_DU_VPS:/srv/jdr/sauvegardes/ ~/sauvegardes-jdr/
```

---

## 10. Ce qui peut mal tourner

**Le site s'affiche mais rien n'arrive en direct.** Reverb. Soit le conteneur
est tombé (`docker compose -f compose.prod.yaml ps`), soit le bundle a été
construit sans `REVERB_APP_KEY`. Dans la console du navigateur, une absence
totale de tentative de connexion WebSocket pointe vers le second cas :
`make prod-build` puis `make prod-up`.

**Un tour reste « en cours de résolution » indéfiniment.** Le conteneur
`queue`. `make prod-logs` montrera l'erreur. Une clé API absente ou un budget
atteint produisent le même symptôme côté joueur.

**Le site n'a plus de style.** Les assets ne sont pas servis. Presque toujours
un `make prod-build` oublié après une modification du front.

**Le certificat a expiré.** Le cron de la section 8 n'est pas en place, ou
échoue en silence. `cat /var/log/jdr-cert.log`.

**Le disque se remplit.** `df -h`, puis `du -sh /srv/jdr/sauvegardes
/var/lib/docker`. L'audio du MJ est purgé automatiquement au-delà de
`VOIX_RETENTION_JOURS`. `docker system prune -a` récupère les images mortes
après plusieurs déploiements.
