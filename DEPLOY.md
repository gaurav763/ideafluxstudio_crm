# Deploying this app

This repository runs on Vercel as a PHP application (the vercel-php runtime in vercel.json) and needs an external MySQL-compatible database. Vercel does not host MySQL for it.

## Required environment variables

Set these in Vercel > Project > Settings > Environment Variables, for Production and Preview:

| Variable | Value |
| --- | --- |
| YBT_DB_HOST | MySQL host, for example gateway01.ap-southeast-1.prod.aws.tidbcloud.com |
| YBT_DB_PORT | 4000 for TiDB Cloud, 3306 for standard MySQL or MariaDB |
| YBT_DB_NAME | the database name, for example ideafluxstudio_crm |
| YBT_DB_USER | the database user |
| YBT_DB_PASS | the database password |
| YBT_DB_SSL | 1 for any cloud database, which requires TLS |

## A redeploy is required after changing them

Environment variables only reach the PHP runtime through a new deployment. Editing them does nothing to the running site until you redeploy: Deployments > the latest deployment > ... > Redeploy. A push to main also deploys.

## First-time databa
