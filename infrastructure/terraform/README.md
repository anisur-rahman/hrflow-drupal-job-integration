# Terraform (AWS)

Reference infrastructure for HRFlow Career Connect. **Nothing here is applied automatically**:
`terraform plan`/`apply` require explicit approval and AWS credentials (GitHub OIDC role).
CI only runs `terraform fmt -check` and `terraform validate` with `-backend=false`.

| Path | Resources |
| --- | --- |
| `environments/production` | Composition: VPC, EKS (terraform-aws-modules), data, registry, edge, GitHub OIDC |
| `modules/data` | RDS MySQL 8 (Multi-AZ, encrypted, backups), ElastiCache Redis (TLS, auth), EFS (encrypted), S3 feed/archive bucket, Secrets Manager secret |
| `modules/registry` | ECR repositories (immutable tags, scan on push) |
| `modules/edge` | WAFv2 web ACL (managed rules + rate limit), CloudFront distribution in front of the ALB, Route 53 alias |
| `modules/github-oidc` | IAM role assumable only by this repository's GitHub Actions `production` environment |
