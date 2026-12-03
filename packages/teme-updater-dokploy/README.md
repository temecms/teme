# teme/updater-dokploy

The Dokploy driver for Teme's updater. It provides two drivers, `dokploy` (a Compose service) and `dokploy-application` (an Application that runs from the image), chosen with `TEME_UPDATER_PLATFORM`.

## Install

It is installed with Teme and found automatically. The settings keep their `teme.updater.dokploy.*` keys and the API key is the one saved under **Settings › Updates**.

## For driver authors

This package is the worked example of a driver. It implements `Teme\Contracts\Updates\UpdaterPlatform` and registers itself through `Teme\Contracts\Updates\UpdaterPlatformRegistrar` from its service provider, and it imports nothing from Teme's application code. See `docs/guides/developers/updater-drivers.md` in Teme for the contract, the optional interfaces and the rules a driver keeps.
