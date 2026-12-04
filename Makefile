# Raccourcis pour le quotidien. Toutes les commandes passent par Docker :
# aucune dependance PHP ou Node n'est requise sur la machine hote.

COMPOSE := docker compose
APP     := $(COMPOSE) exec app
RUN     := $(COMPOSE) run --rm --no-deps app

.DEFAULT_GOAL := help
.PHONY: help install up down restart logs shell mysql redis pma fresh seed \
        regles test lint stan check interface build assets clear cle voix voix-stop \
        prod-build prod-up prod-down prod-logs prod-shell prod-migrate \
        prod-cache prod-cert prod-sauvegarde prod-deploy prod-seed prod-admin

help: ## Affiche cette aide
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}'

install: ## Premiere installation : build, dependances, base et assets
	cp -n .env.example .env || true
	$(COMPOSE) build
	$(COMPOSE) up -d
	$(RUN) composer install
	$(APP) php artisan key:generate
	$(APP) php artisan migrate --seed
	$(RUN) npm install
	$(RUN) npm run build
	@echo ""
	@echo "Application    : http://localhost:8095"
	@echo "Administration : http://localhost:8095/admin"
	@echo "WebSockets     : ws://localhost:8096"
	@echo "Mailpit        : http://localhost:8027"

up: ## Demarre la stack
	$(COMPOSE) up -d

down: ## Arrete la stack
	$(COMPOSE) down

restart: ## Redemarre la stack
	$(COMPOSE) restart

logs: ## Suit les journaux applicatifs
	$(COMPOSE) logs -f app nginx vite queue reverb

shell: ## Ouvre un shell dans le conteneur applicatif
	$(APP) sh

mysql: ## Ouvre un client MySQL sur la base de developpement
	$(COMPOSE) exec mysql mysql -ujdr -psecret jdr

redis: ## Ouvre un client Redis
	$(COMPOSE) exec redis redis-cli

pma: ## Demarre phpMyAdmin (profil tools) sur http://localhost:8097
	$(COMPOSE) --profile tools up -d phpmyadmin

fresh: ## Recree la base et rejoue les seeders
	$(APP) php artisan migrate:fresh --seed

seed: ## Rejoue les seeders
	$(APP) php artisan db:seed

regles: ## Reimporte les regles depuis docs/regles.md (cree une nouvelle version)
	$(APP) php artisan regles:importer docs/regles.md

test: ## Lance la suite Pest (aucun appel a l'API Anthropic)
	$(APP) php artisan test

lint: ## Formate le code (Pint + Prettier)
	$(RUN) ./vendor/bin/pint
	$(RUN) npm run format

stan: ## Analyse statique
	$(RUN) ./vendor/bin/phpstan analyse

voix: ## Demarre la voix locale du MJ (premiere fois : ~5 min de construction)
	$(COMPOSE) --profile voix up -d --build tts
	@echo ""
	@echo "Voix locale prete. Elle remplace celle du navigateur dans la salle"
	@echo "de jeu, et sonne pareil pour tous les joueurs."

voix-stop: ## Arrete la voix locale (le navigateur reprend la main)
	$(COMPOSE) --profile voix stop tts

cle: ## A lancer APRES avoir renseigne ANTHROPIC_API_KEY dans le .env
	$(APP) php artisan config:clear
	$(COMPOSE) up -d --force-recreate app queue scheduler reverb
	@echo ""
	@echo "Cle prise en compte. Verifiez-le sur http://localhost:8095/admin :"
	@echo "le panneau « Etat du fournisseur » doit annoncer le modele reel."

check: lint stan interface test ## Formate, analyse et teste

interface: ## Monte les composants Vue et clique dessus
	$(COMPOSE) exec -T vite npm test

build: ## Reconstruit les images Docker
	$(COMPOSE) build --no-cache

assets: ## Compile les assets front pour la production
	$(RUN) npm run build

clear: ## Vide les caches Laravel
	$(APP) php artisan optimize:clear

##@ Production

PROD := docker compose -f compose.prod.yaml

prod-build: ## Construit les images de production (a refaire a chaque changement de domaine)
	$(PROD) build

prod-up: ## Demarre la stack de production
	$(PROD) up -d

prod-down: ## Arrete la stack de production
	$(PROD) down

prod-logs: ## Suit les journaux de production
	$(PROD) logs -f app web queue reverb scheduler

prod-shell: ## Shell dans le conteneur applicatif de production
	$(PROD) exec app sh

prod-migrate: ## Applique les migrations en production
	$(PROD) exec app php artisan migrate --force

prod-seed: ## Charge modeles, tarifs et regles (indispensable a la premiere installation)
	$(PROD) exec app php artisan db:seed --force

prod-admin: ## Cree le premier compte administrateur
	$(PROD) exec app php artisan jdr:creer-admin

prod-cache: ## Met en cache configuration, routes et vues
	$(PROD) exec app php artisan config:cache
	$(PROD) exec app php artisan route:cache
	$(PROD) exec app php artisan view:cache

prod-cert: ## Emet le certificat TLS (une seule fois, a l'installation)
	./docker/certificat.sh emettre

prod-sauvegarde: ## Sauvegarde la base maintenant
	./docker/sauvegarder.sh

prod-deploy: ## Met a jour : recupere, reconstruit, migre, recache
	git pull
	$(PROD) build
	$(PROD) up -d
	$(PROD) exec app php artisan migrate --force
	$(PROD) exec app php artisan config:cache
	$(PROD) exec app php artisan route:cache
	$(PROD) exec app php artisan view:cache
	$(PROD) restart queue scheduler reverb
	@echo "Deploiement termine."
