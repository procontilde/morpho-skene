.PHONY: up down restart logs test migrate seed build-frontend dev-frontend dev hosts shell-api shell-db shell-queue install

install: up
	docker exec morphoskene_api composer install --no-interaction --prefer-dist --optimize-autoloader
	docker exec morphoskene_api test -f .env || cp .env.example .env
	docker exec morphoskene_api php artisan key:generate --ansi

up:
	docker-compose up -d --wait

dev: up
	cd packages/frontend-angular && npx ng serve --host 0.0.0.0

hosts:
	@echo ""
	@echo "Add to /etc/hosts (requires sudo):"
	@echo "  127.0.0.1  demo.localhost"
	@echo "  127.0.0.1  acme.localhost"
	@echo ""
	@echo "Auto-add (will prompt for password):"
	@echo "  sudo sh -c 'echo \"127.0.0.1 demo.localhost\" >> /etc/hosts && echo \"127.0.0.1 acme.localhost\" >> /etc/hosts'"
	@echo ""

down:
	docker-compose down

restart:
	docker-compose restart

logs:
	docker-compose logs -f

test:
	docker exec morphoskene_api php artisan test

migrate:
	docker exec morphoskene_api php artisan migrate --force

seed:
	docker exec morphoskene_api php artisan db:seed --force

build-frontend:
	cd packages/frontend-angular && npm run build

dev-frontend:
	cd packages/frontend-angular && npx ng serve --host 0.0.0.0

shell-api:
	docker exec -it morphoskene_api bash

shell-db:
	docker exec -it morphoskene_db mysql -u morpho_user -pmorpho_password morphoskene_db

shell-queue:
	docker exec -it morphoskene_queue bash
