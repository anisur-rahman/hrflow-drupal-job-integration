# ECS/Fargate alternative

For teams that prefer ECS over EKS, the same images run as three ECS services plus scheduled tasks:

| ECS resource | Image / command | Kubernetes equivalent |
| --- | --- | --- |
| Service `hrflow-web` (ALB target) | `web` (nginx) + `app` (php-fpm) sidecar in one task | `deployment-web` |
| Service `hrflow-worker` (no load balancer) | `app`: `drush queue:run hrflow_job_import --time-limit=240` loop | `deployment-worker` |
| EventBridge Scheduler → RunTask every 5 min | `app`: `drush hrflow:jobs:cron` | `cronjob scheduler` |
| EventBridge Scheduler → RunTask every 15 min | `app`: `drush cron` | `cronjob drupal-cron` |
| One-off RunTask in the pipeline (before service update) | `app`: `drush deploy -y` | Helm `job-deploy` hook |

Files use an EFS access point mounted at `web/sites/default/files` and `private`; secrets are
injected from AWS Secrets Manager through the task definition `secrets` block. See
`task-definition-web.json` and `task-definition-worker.json`. Nothing is created automatically.
