#!/bin/bash

# install app requirements
bash scripts/install.sh

# build docker containers
docker compose up --build
