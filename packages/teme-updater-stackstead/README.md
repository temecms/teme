# teme/updater-stackstead

The Stackstead driver for Teme's updater, chosen with `TEME_UPDATER_PLATFORM=stackstead`. It deploys a release to a Stackstead deploy group with the group's deploy token, follows the deployment it started, and switches back by deploying the old release.

## Requirements

Stackstead from the release that lets a deploy token read the deployments it started (Stackstead's issue 735). An older Stackstead accepts the deploy but refuses to show it, so Teme can't follow the update.

## Install

It is installed with Teme and found automatically. Set `TEME_STACKSTEAD_URL` to the Stackstead panel's address, and paste a deploy token made for the site's deploy group under **Settings › Updates**, or set it on the server as `TEME_STACKSTEAD_TOKEN`.

## What it does

- `start()` asks Stackstead to deploy the release's tag with `POST /api/v1/deploy?wait=false`, and remembers the deployment Stackstead returns.
- `deployment()` reads that remembered deployment with `GET /api/v1/deploy/{id}`.
- `check()` proves the address and the token with `GET /api/v1/whoami`.

It reads no part's health yet: Teme counts the workers and the scheduler as checked by the host once the deployment has succeeded. It imports nothing from Teme's application code. See `docs/guides/developers/updater-drivers.md` in Teme for the contract.
