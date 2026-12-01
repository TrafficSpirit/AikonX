<?php
require __DIR__ . '/../public/contact-handler.php';
function check($condition, $message) { if (!$condition) throw new Exception($message); }
$dir = sys_get_temp_dir().'/aikx-contact-'.bin2hex(random_bytes(8));
$mailCount = 0; $events = [];
$send = function($reply,$subject,$body) use (&$mailCount) { $mailCount++; return true; };
$track = function($event) use (&$events) { $events[]=$event; return true; };
$base = ['name'=>'Test Visitor','email'=>'test@example.test','message'=>'Labelled local test only','dapem_event_id'=>'00000000-0000-4000-a000-000000000001','dapem_analytics_consent'=>'granted','dapem_path'=>'/contact/'];
try {
  $bad=$base; $bad['email']="a@example.test\r\nBcc: other@example.test";
  check(aikxContact($bad,[],[],$send,$track,$dir)[0]===422,'Reject header injection');
  check($mailCount===0 && count($events)===0,'Invalid forms do not send or track');
  $trap=$base; $trap['bot-field']='bot';
  check(aikxContact($trap,[],[],$send,$track,$dir)[1]['accepted']===false,'Honeypots do not count');
  $failed=aikxContact($base,[],[],function(){return false;},$track,$dir);
  check($failed[0]===502 && count($events)===0,'A failed mail handoff cannot create an enquiry event');
  $ok=aikxContact($base,[],[],$send,$track,$dir);
  check($ok[1]['accepted'] && $ok[1]['trackingRecorded'],'Accepted mail creates a signed-event candidate');
  aikxContact($base,[],[],$send,$track,$dir);
  check($mailCount===1 && count($events)===1,'Retries cannot send duplicate mail or events');
  check(!isset($events[0]['email']) && !isset($events[0]['name']) && !isset($events[0]['message']),'Dapem event contains no personal form fields');
  $denied=$base; $denied['dapem_event_id']='00000000-0000-4000-a000-000000000002'; $denied['dapem_analytics_consent']='denied';
  aikxContact($denied,[],[],$send,$track,$dir);
  check($mailCount===2 && count($events)===1,'Consent denied still delivers enquiries but does not track');
  $retry=$base; $retry['dapem_event_id']='00000000-0000-4000-a000-000000000003'; $retry['dapem_test_id']='00000000-0000-4000-a000-000000000099';
  aikxContact($retry,[],[],$send,function(){return false;},$dir);
  $retried=aikxContact($retry,[],[],$send,$track,$dir);
  check($mailCount===3 && $retried[1]['trackingRecorded'],'Collector failures retry without resending the enquiry');
  check($events[1]['testId']===$retry['dapem_test_id'],'Labelled tests retain their collector challenge');
  $bodies = [];
  $capture = function($reply,$subject,$body) use (&$bodies) { $bodies[] = $body; return true; };
  $svc = $base; $svc['dapem_event_id']='00000000-0000-4000-a000-000000000004'; $svc['service']='ux_ui_design'; $svc['source_url']='https://aikonx.com.au/services/ux-ui-design/'; $svc['page']='UX/UI Design service page'; $svc['dapem_path']='/services/ux-ui-design/';
  check(aikxContact($svc,[],[],$capture,$track,$dir)[1]['accepted'],'Service-page enquiries are accepted');
  check(strpos($bodies[0],'Service: ux_ui_design')!==false && strpos($bodies[0],'Source URL: https://aikonx.com.au/services/ux-ui-design/')!==false,'Owner email includes service and source URL');
  check(end($events)['path']==='/services/ux-ui-design/','Service paths are allowed');
  $evil = $base; $evil['dapem_event_id']='00000000-0000-4000-a000-000000000005'; $evil['service']='bad'; $evil['source_url']='https://evil.example/x'; $evil['dapem_path']='/other/';
  aikxContact($evil,[],[],$capture,$track,$dir);
  check(strpos($bodies[1],'Service:')===false && strpos($bodies[1],'Source URL:')===false && end($events)['path']==='/contact/','Unknown service, foreign URL and path are ignored');
  $q = $base; $q['dapem_event_id']='00000000-0000-4000-a000-000000000006'; $q['budget_band']='1500_3000'; $q['term_openness']='maybe'; $q['landing_page']='/services/seo/'; $q['referrer_page']='https://www.google.com/search'; $q['branch']='AI Search & SEO';
  $before = count($bodies);
  check(aikxContact($q,[],[],$capture,$track,$dir)[1]['accepted'],'Qualified enquiries are accepted');
  $qb = $bodies[$before];
  foreach(['Monthly budget: $1,500–$3,000','Open to 12 months: Maybe','Landing page: /services/seo/','Referrer: https://www.google.com/search','Branch: AI Search & SEO'] as $line) check(strpos($qb,$line)!==false,'Email body has '.$line);
  $sentMails = $mailCount;
  foreach(['budget_band'=>'bogus','term_openness'=>'later'] as $k=>$v) { $u=$base; $u['dapem_event_id']='00000000-0000-4000-a000-0000000000'.($k==='budget_band'?'07':'08'); $u[$k]=$v; check(aikxContact($u,[],[],$send,$track,$dir)[0]===422,'Unknown '.$k.' is rejected with 422'); }
  check($mailCount===$sentMails,'Rejected values send no mail');
  $np = $base; $np['dapem_event_id']='00000000-0000-4000-a000-000000000009';
  $b2 = count($bodies); aikxContact($np,[],[],$capture,$track,$dir);
  check(strpos($bodies[$b2],'Monthly budget: Not provided')!==false && strpos($bodies[$b2],'Branch: ')!==false,'Missing budget is accepted and labelled Not provided');
  $long = $base; $long['dapem_event_id']='00000000-0000-4000-a000-00000000000a'; $long['landing_page']="/x\r\nBcc: a@b.test".str_repeat('a',500); $long['branch']=str_repeat('b',500);
  $b3 = count($bodies); aikxContact($long,[],[],$capture,$track,$dir);
  $lines = explode("\n",$bodies[$b3]);
  $lp = array_values(array_filter($lines,function($l){return strpos($l,'Landing page: ')===0;}))[0];
  check(strlen($lp)<=300+strlen('Landing page: ') && !preg_match('/^Bcc:/m',$bodies[$b3]),'Landing page is capped and newline-stripped');
  foreach($events as $ev) check(!isset($ev['budget_band']) && !isset($ev['landing_page']) && !isset($ev['branch']) && !isset($ev['referrer_page']),'Dapem event carries no qualification fields');
  echo "Sample enquiry email body:\n----\n".$qb."\n----\n";
  echo "Contact acceptance, consent, deduplication, collector retries and PII isolation pass.\n";
} finally {
  foreach(glob($dir.'/*.json')?:[] as $file) unlink($file);
  if(is_dir($dir)) rmdir($dir);
}
