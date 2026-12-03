<?php
// Run via drush php:script scripts/sync.php from project root.
$base = getenv('HRFLOW_FEED_BASE') ?: 'http://host.docker.internal:8000';
foreach (['usajobs','workday','greenhouse'] as $source) {
  try {
    $response = \Drupal::httpClient()->get($base.'/api/jobs/'.$source,['timeout'=>20,'allow_redirects'=>FALSE]);
    $raw = $response->getBody()->read(5000001); if (strlen($raw)>5000000 || !$response->getBody()->eof()) throw new \RuntimeException('Feed too large or incomplete');
    $payload = json_decode($raw,TRUE,512,JSON_THROW_ON_ERROR);
    $records = $payload[$source==='workday'?'jobPostings':'jobs'] ?? NULL;
    if (!is_array($records)) throw new \RuntimeException('Missing records');
    foreach ($records as $x) {
      $job = match($source) {
        'usajobs'=>['external_id'=>$x['job_id']??'', 'title'=>$x['title']??'', 'organization'=>$x['agency']??'', 'location'=>$x['location']??'', 'apply'=>$x['apply_url']??''],
        'workday'=>['external_id'=>$x['requisitionId']??'', 'title'=>$x['jobTitle']??'', 'organization'=>$x['companyName']??'', 'location'=>$x['locationName']??'', 'apply'=>$x['externalPath']??''],
        'greenhouse'=>['external_id'=>(string)($x['id']??''), 'title'=>$x['title']??'', 'organization'=>$x['company']??'', 'location'=>$x['location']['name']??'', 'apply'=>$x['absolute_url']??''],
      };
      $job += ['source'=>$source,'department'=>$x['department']??'', 'description'=>$x['description']??'', 'work_mode'=>$x['work_mode']??'', 'employment'=>$x['employment']??'', 'salary_min'=>$x['salary_min']??NULL,'salary_max'=>$x['salary_max']??NULL,'closing'=>$x['closing']??NULL,'status'=>$x['status']??'open'];
      \Drupal::queue('hrflow_jobs')->createItem($job);
    }
    print "$source: queued ".count($records)."\n";
  } catch (\Throwable $e) { \Drupal::logger('hrflow_jobs')->error('Feed @source failed: @error',['@source'=>$source,'@error'=>$e->getMessage()]); fwrite(STDERR,"$source failed\n"); }
}
