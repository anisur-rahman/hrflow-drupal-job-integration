# AWS deployment

> Nothing in this repository creates billable AWS resources automatically. Terraform is only
> validated in CI; `deploy.yml` runs only on manual dispatch through a protected environment.

```mermaid
flowchart TB
  U[Visitors] --> R53[Route 53] --> CF[CloudFront] --> WAF[AWS WAF<br/>managed rules + rate limit]
  WAF --> ALB[Application Load Balancer]
  subgraph EKS["Amazon EKS (private subnets, 3 AZs)"]
    WEB[Web pods<br/>nginx + php-fpm<br/>HPA 2–10]
    WRK[Queue worker pods<br/>HPA 1–6]
    CRON[CronJobs<br/>scheduler · drupal cron]
    DEP[Deploy Job<br/>drush deploy, once per release]
  end
  ALB --> WEB
  WEB & WRK & CRON & DEP --> RDS[(RDS MySQL 8<br/>Multi-AZ)]
  WEB & WRK & CRON --> REDIS[(ElastiCache Redis<br/>TLS + auth)]
  WEB & WRK & CRON --> EFS[(EFS<br/>public + private files)]
  WEB --> SOLR[Solr / SolrCloud]
  WRK --> S3[(S3 feed bucket)]
  WRK -->|allowlisted HTTPS| EXT[Recruitment APIs]
  SM[Secrets Manager] -->|External Secrets| EKS
  ECR[ECR] --> EKS
  EKS --> CW[CloudWatch logs, metrics, alarms]
```

## Components
| AWS service | Use | Defined in |
| --- | --- | --- |
| VPC (3 AZ) | Public subnets for ALB/NAT, private for EKS and data | terraform `environments/production` (terraform-aws-modules/vpc) |
| EKS 1.31 (ARM Graviton nodes) | Web, worker, CronJob, deploy Job | terraform (terraform-aws-modules/eks), `infrastructure/helm/hrflow` |
| ECR | `app` and `web` images, immutable tags, scan on push | `modules/registry` |
| RDS MySQL 8.0 | Multi-AZ, encrypted, 14-day backups, managed master password, deletion protection | `modules/data` |
| ElastiCache Redis | Cache, locks, flood; TLS + auth, multi-AZ | `modules/data` |
| EFS | `sites/default/files` + `private` (ReadWriteMany), backups enabled | `modules/data` |
| S3 | Feed/archive bucket, versioned, KMS, public access blocked | `modules/data` |
| Secrets Manager | Runtime secrets (synced by External Secrets) | `modules/data`, Helm `externalsecret.yaml` |
| IAM | IRSA role for pods (S3, secrets); GitHub OIDC deploy role (production environment only) | `modules/github-oidc` |
| ALB | AWS Load Balancer Controller via Ingress annotations | Helm `ingress.yaml` |
| CloudFront + WAF | Edge TLS, managed rule sets, IP rate limiting | `modules/edge` |
| Route 53 | Alias to CloudFront | `modules/edge` |
| CloudWatch | Log group, Container Insights, alarms | terraform + cluster add-ons |

## Workload separation
- **Web**: `deployment-web.yaml` (nginx + php-fpm), readiness/liveness probes, PDB, HPA.
- **Workers**: `deployment-worker.yaml` loops `drush queue:run hrflow_job_import --time-limit=240`.
- **Scheduled**: `cronjobs.yaml` — `drush hrflow:jobs:cron` every 5 min, `drush cron` every 15 min, `concurrencyPolicy: Forbid`.
- **Deploy**: `job-deploy.yaml` Helm hook runs `drush deploy` (updatedb → config:import → cache:rebuild → deploy hooks) **once** before new pods take traffic. Pods never run updates themselves.

## Procedure
1. `terraform -chdir=infrastructure/terraform/environments/production init -backend-config=...` → `plan` → reviewed `apply` (manual).
2. Install cluster add-ons: AWS Load Balancer Controller, EFS CSI driver, External Secrets Operator, metrics-server.
3. Put secrets in Secrets Manager (`hrflow/production/drupal`): `DRUPAL_DB_*`, `DRUPAL_HASH_SALT`, `REDIS_*`, `SOLR_*`, provider credentials.
4. Configure the GitHub `production` environment with required reviewers and variables (`AWS_REGION`, `EKS_CLUSTER_NAME`, `ECR_PREFIX`, `SITE_HOST`) and secret `AWS_DEPLOY_ROLE_ARN`.
5. Run **Deploy** (workflow_dispatch) with an image tag → build/push → `helm upgrade --atomic` → smoke tests.
6. First install only: run `drush site:install --existing-config` from a one-off pod, then seed canonical terms.

## ECS/Fargate alternative
See `infrastructure/ecs/README.md` (same images; services for web and workers, EventBridge Scheduler for cron, one-off RunTask for `drush deploy`).
