SHELL := /bin/bash

################
# Docker compose
################

dc_build:
	docker compose -f ./docker/compose.yaml build

dc_start:
	docker compose -f ./docker/compose.yaml start

dc_stop:
	docker compose -f ./docker/compose.yaml stop

dc_up:
	docker compose -f ./docker/compose.yaml up -d --remove-orphans

dc_down:
	docker compose -f ./docker/compose.yaml down

dc_ps:
	docker compose -f ./docker/compose.yaml ps

dc_logs:
	docker compose -f ./docker/compose.yaml logs -f

dc_purge:
	docker compose -f ./docker/compose.yaml down -v --rmi=all --remove-orphans


#####
# App
#####

app_bash:
	docker compose -f ./docker/compose.yaml exec -u www-data app bash
