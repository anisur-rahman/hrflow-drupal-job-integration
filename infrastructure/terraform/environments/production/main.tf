terraform {
  required_version = ">= 1.6"
  required_providers {
    aws    = { source = "hashicorp/aws", version = "~> 5.80" }
    random = { source = "hashicorp/random", version = "~> 3.6" }
  }
  # Remote state; values supplied with -backend-config at init time.
  backend "s3" {}
}

provider "aws" {
  region = var.region
  default_tags { tags = local.tags }
}

variable "region" {
  type    = string
  default = "us-east-1"
}
variable "name" {
  type    = string
  default = "hrflow-prod"
}
variable "domain_name" { type = string }
variable "zone_id" { type = string }
variable "cloudfront_certificate_arn" { type = string }
variable "alb_dns_name" {
  type        = string
  description = "DNS name of the ALB created by the AWS Load Balancer Controller (known after the first Helm release)."
}
variable "github_repository" {
  type    = string
  default = "anisur-rahman/hrflow-drupal-job-integration"
}

locals {
  tags = { Project = "hrflow-career-connect", Environment = "production", ManagedBy = "terraform" }
}

module "vpc" {
  source              = "terraform-aws-modules/vpc/aws"
  version             = "~> 5.16"
  name                = var.name
  cidr                = "10.20.0.0/16"
  azs                 = ["${var.region}a", "${var.region}b", "${var.region}c"]
  private_subnets     = ["10.20.1.0/24", "10.20.2.0/24", "10.20.3.0/24"]
  public_subnets      = ["10.20.101.0/24", "10.20.102.0/24", "10.20.103.0/24"]
  enable_nat_gateway  = true
  single_nat_gateway  = false
  public_subnet_tags  = { "kubernetes.io/role/elb" = 1 }
  private_subnet_tags = { "kubernetes.io/role/internal-elb" = 1 }
}

module "eks" {
  source                         = "terraform-aws-modules/eks/aws"
  version                        = "~> 20.31"
  cluster_name                   = var.name
  cluster_version                = "1.31"
  vpc_id                         = module.vpc.vpc_id
  subnet_ids                     = module.vpc.private_subnets
  cluster_endpoint_public_access = false
  enable_irsa                    = true
  eks_managed_node_groups = {
    web = {
      instance_types = ["m7g.large"]
      ami_type       = "AL2023_ARM_64_STANDARD"
      min_size       = 2
      max_size       = 6
      desired_size   = 3
    }
  }
}

module "registry" {
  source = "../../modules/registry"
  name   = var.name
  tags   = local.tags
}

module "data" {
  source                = "../../modules/data"
  name                  = var.name
  vpc_id                = module.vpc.vpc_id
  private_subnet_ids    = module.vpc.private_subnets
  app_security_group_id = module.eks.node_security_group_id
  tags                  = local.tags
}

module "edge" {
  source          = "../../modules/edge"
  name            = var.name
  domain_name     = var.domain_name
  zone_id         = var.zone_id
  alb_dns_name    = var.alb_dns_name
  certificate_arn = var.cloudfront_certificate_arn
  tags            = local.tags
}

module "github_oidc" {
  source              = "../../modules/github-oidc"
  name                = var.name
  repository          = var.github_repository
  ecr_repository_arns = [for url in values(module.registry.repository_urls) : "arn:aws:ecr:${var.region}:${data.aws_caller_identity.current.account_id}:repository/${split("/", url)[1]}"]
  eks_cluster_arn     = module.eks.cluster_arn
}

resource "aws_cloudwatch_log_group" "app" {
  name              = "/hrflow/${var.name}/application"
  retention_in_days = 90
}

data "aws_caller_identity" "current" {}

output "ecr_repositories" { value = module.registry.repository_urls }
output "db_endpoint" { value = module.data.db_endpoint }
output "redis_endpoint" { value = module.data.redis_endpoint }
output "efs_id" { value = module.data.efs_id }
output "feeds_bucket" { value = module.data.feeds_bucket }
output "deploy_role_arn" { value = module.github_oidc.role_arn }
