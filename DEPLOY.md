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

## Function region

Run the functions in the same region as the database. A database in Singapore with functions in Washington, D.C. costs roughly three seconds per page in round trips. Set it in Project Settings > Functions > Function Region > Asia Pacific > Singapore, then redeploy. A new deployment is required for a region change to take effect.

## First-time database setup

Import database/schema.sql once into an empty database. It creates the schema only, with no accounts. Create the owner user next, either with database/seed.php on a machine that has PHP, or by inserting a users row with a PHP password_hash() value. The demo logins from the seeder, owner@ybt.demo / Owner@12345 and manager@ybt.demo / Manager@12345, must be changed before any real client data goes in.
