variable "name" { type = string }
variable "vpc_id" { type = string }
variable "private_subnet_ids" { type = list(string) }
variable "app_security_group_id" {
  type        = string
  description = "Security group of EKS nodes/pods allowed to reach the data tier."
}
variable "db_instance_class" {
  type    = string
  default = "db.r6g.large"
}
variable "redis_node_type" {
  type    = string
  default = "cache.r7g.large"
}
variable "tags" {
  type    = map(string)
  default = {}
}

resource "aws_security_group" "data" {
  name_prefix = "${var.name}-data-"
  vpc_id      = var.vpc_id
  tags        = var.tags
}

resource "aws_vpc_security_group_ingress_rule" "from_app" {
  for_each                     = { mysql = 3306, redis = 6379, nfs = 2049 }
  security_group_id            = aws_security_group.data.id
  referenced_security_group_id = var.app_security_group_id
  from_port                    = each.value
  to_port                      = each.value
  ip_protocol                  = "tcp"
}

resource "aws_db_subnet_group" "this" {
  name       = var.name
  subnet_ids = var.private_subnet_ids
}

resource "aws_db_instance" "mysql" {
  identifier                          = var.name
  engine                              = "mysql"
  engine_version                      = "8.0"
  instance_class                      = var.db_instance_class
  allocated_storage                   = 100
  max_allocated_storage               = 500
  storage_encrypted                   = true
  multi_az                            = true
  db_name                             = "drupal"
  username                            = "drupal"
  manage_master_user_password         = true
  iam_database_authentication_enabled = true
  db_subnet_group_name                = aws_db_subnet_group.this.name
  vpc_security_group_ids              = [aws_security_group.data.id]
  backup_retention_period             = 14
  deletion_protection                 = true
  skip_final_snapshot                 = false
  final_snapshot_identifier           = "${var.name}-final"
  performance_insights_enabled        = true
  copy_tags_to_snapshot               = true
  tags                                = var.tags
}

resource "aws_elasticache_subnet_group" "this" {
  name       = var.name
  subnet_ids = var.private_subnet_ids
}

resource "random_password" "redis" {
  length  = 32
  special = false
}

resource "aws_elasticache_replication_group" "redis" {
  replication_group_id       = var.name
  description                = "Drupal cache, locks and flood control"
  engine                     = "redis"
  node_type                  = var.redis_node_type
  num_cache_clusters         = 2
  automatic_failover_enabled = true
  multi_az_enabled           = true
  at_rest_encryption_enabled = true
  transit_encryption_enabled = true
  auth_token                 = random_password.redis.result
  subnet_group_name          = aws_elasticache_subnet_group.this.name
  security_group_ids         = [aws_security_group.data.id]
  tags                       = var.tags
}

resource "aws_efs_file_system" "files" {
  creation_token = var.name
  encrypted      = true
  tags           = merge(var.tags, { Name = "${var.name}-files" })
}

resource "aws_efs_mount_target" "files" {
  for_each        = toset(var.private_subnet_ids)
  file_system_id  = aws_efs_file_system.files.id
  subnet_id       = each.value
  security_groups = [aws_security_group.data.id]
}

resource "aws_efs_backup_policy" "files" {
  file_system_id = aws_efs_file_system.files.id
  backup_policy { status = "ENABLED" }
}

resource "aws_s3_bucket" "feeds" {
  bucket_prefix = "${var.name}-feeds-"
  tags          = var.tags
}

resource "aws_s3_bucket_versioning" "feeds" {
  bucket = aws_s3_bucket.feeds.id
  versioning_configuration { status = "Enabled" }
}

resource "aws_s3_bucket_server_side_encryption_configuration" "feeds" {
  bucket = aws_s3_bucket.feeds.id
  rule {
    apply_server_side_encryption_by_default { sse_algorithm = "aws:kms" }
  }
}

resource "aws_s3_bucket_public_access_block" "feeds" {
  bucket                  = aws_s3_bucket.feeds.id
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_secretsmanager_secret" "drupal" {
  name        = "${var.name}/drupal"
  description = "Runtime secrets synced into Kubernetes by External Secrets (hash salt, provider credentials). Values are set out of band."
  tags        = var.tags
}

output "db_endpoint" { value = aws_db_instance.mysql.address }
output "db_master_secret_arn" { value = aws_db_instance.mysql.master_user_secret[0].secret_arn }
output "redis_endpoint" { value = aws_elasticache_replication_group.redis.primary_endpoint_address }
output "efs_id" { value = aws_efs_file_system.files.id }
output "feeds_bucket" { value = aws_s3_bucket.feeds.bucket }
output "secret_arn" { value = aws_secretsmanager_secret.drupal.arn }
