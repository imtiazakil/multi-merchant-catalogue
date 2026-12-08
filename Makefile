.PHONY: up down test logs

up:      ## Build and start the API on http://localhost:8000
	docker compose up --build

down:    ## Stop and remove containers and the database volume
	docker compose down -v

test:    ## Run the integration tests against the real PostgreSQL container
	docker compose exec app composer test

logs:
	docker compose logs -f app
