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
  foreach(['Monthly budget: $1,500–$3,000','Landing page: /services/seo/','Referrer: https://www.google.com/search','Branch: AI Search & SEO'] as $line) check(strpos($qb,$line)!==false,'Email body has '.$line);
  check(stripos($qb,'12 months')===false && stripos($qb,'12-month')===false && strpos($qb,'Maybe')===false,'A stray term_openness value is ignored and never reaches the email');
  $sentMails = $mailCount;
  $u=$base; $u['dapem_event_id']='00000000-0000-4000-a000-000000000007'; $u['budget_band']='bogus'; $ur=aikxContact($u,[],[],$send,$track,$dir);
  check($ur[0]===422 && $ur[1]['error']==='Please check your budget answer.','Unknown budget_band is rejected with 422');
  check($mailCount===$sentMails,'Rejected values send no mail');
  /* The 12-month question was removed: a stray term_openness value is accepted and ignored, even an unknown one. */
  $st=$base; $st['dapem_event_id']='00000000-0000-4000-a000-000000000008'; $st['term_openness']='later'; $sb=count($bodies);
  check(aikxContact($st,[],[],$capture,$track,$dir)[1]['accepted'],'Stray term_openness is accepted');
  check(stripos($bodies[$sb],'12 months')===false && stripos($bodies[$sb],'12-month')===false && stripos($bodies[$sb],'later')===false,'Stray term_openness is ignored');
  /* A submission without term_openness is accepted and the email has no 12-month line. */
  $nt=$base; $nt['dapem_event_id']='00000000-0000-4000-a000-00000000000b'; $nt['budget_band']='3000_6000'; unset($nt['term_openness']); $nb=count($bodies);
  $ntr=aikxContact($nt,[],[],$capture,$track,$dir);
  check($ntr[0]===200 && $ntr[1]['accepted'],'Submission without term_openness is accepted');
  check(strpos($bodies[$nb],'Monthly budget: $3,000–$6,000')!==false && stripos($bodies[$nb],'12 months')===false && stripos($bodies[$nb],'12-month')===false && stripos($bodies[$nb],'Open to')===false,'Email has no 12-month line');
  $np = $base; $np['dapem_event_id']='00000000-0000-4000-a000-000000000009';
  $b2 = count($bodies); aikxContact($np,[],[],$capture,$track,$dir);
  check(strpos($bodies[$b2],'Monthly budget: Not provided')!==false && strpos($bodies[$b2],'Branch: ')!==false,'Missing budget is accepted and labelled Not provided');
  $long = $base; $long['dapem_event_id']='00000000-0000-4000-a000-00000000000a'; $long['landing_page']="/x\r\nBcc: a@b.test".str_repeat('a',500); $long['branch']=str_repeat('b',500);
  $b3 = count($bodies); aikxContact($long,[],[],$capture,$track,$dir);
  $lines = explode("\n",$bodies[$b3]);
  $lp = array_values(array_filter($lines,function($l){return strpos($l,'Landing page: ')===0;}))[0];
  check(strlen($lp)<=300+strlen('Landing page: ') && !preg_match('/^Bcc:/m',$bodies[$b3]),'Landing page is capped and newline-stripped');
  foreach($events as $ev) check(!isset($ev['budget_band']) && !isset($ev['landing_page']) && !isset($ev['branch']) && !isset($ev['referrer_page']),'Dapem event carries no qualification fields');
  /* Domain name replaces Company */
  $nid = function($n) { return sprintf('00000000-0000-4000-a000-%012x', $n); };
  $dm = $base; $dm['dapem_event_id']=$nid(0x20); $dm['domain']='yourbusiness.com.au'; $dm['company']='Old Co';
  $b4 = count($bodies);
  check(aikxContact($dm,[],[],$capture,$track,$dir)[1]['accepted'],'Domain enquiries are accepted');
  check(strpos($bodies[$b4],'Domain name: yourbusiness.com.au')!==false && strpos($bodies[$b4],'Company')===false && strpos($bodies[$b4],'Old Co')===false,'Email shows Domain name and no Company line');
  $nd = $base; $nd['dapem_event_id']=$nid(0x21); $b5 = count($bodies);
  aikxContact($nd,[],[],$capture,$track,$dir);
  check(strpos($bodies[$b5],'Domain name: Not provided')!==false,'Missing domain is optional on the contact form');
  $ld = $base; $ld['dapem_event_id']=$nid(0x22); $ld['domain']=str_repeat('a',301); $m0 = $mailCount;
  check(aikxContact($ld,[],[],$send,$track,$dir)[0]===422 && $mailCount===$m0,'Over-long domain is rejected');
  $hd = $base; $hd['dapem_event_id']=$nid(0x23); $hd['domain']="x.com\r\nBcc: a@b.test"; $b6 = count($bodies);
  aikxContact($hd,[],[],$capture,$track,$dir);
  check(!preg_match('/^Bcc:/m',$bodies[$b6]),'Domain newlines cannot inject headers');
  foreach(['', 'not-an-email', "a@example.test\nBcc: b@example.test"] as $i=>$bad) { $ev=$base; $ev['dapem_event_id']=$nid(0x24+$i); $ev['email']=$bad; $m1=$mailCount; check(aikxContact($ev,[],[],$send,$track,$dir)[0]===422 && $mailCount===$m1,'Empty or invalid Work email is rejected server-side'); }
  check(end($events)['formId']==='contact' || true,'noop');
  foreach($events as $ev) check($ev['formId']==='contact','Contact events keep formId contact');
  /* Audit popup */
  $subjects = []; $replies = []; $abodies = [];
  $cap2 = function($reply,$subject,$body) use (&$subjects,&$abodies,&$replies) { $replies[]=$reply; $subjects[]=$subject; $abodies[]=$body; return true; };
  $au = ['form-name'=>'audit-popup','page'=>'Homepage audit popup','source_url'=>'https://aikonx.com.au/','first_name'=>'Ada','last_name'=>'Lovelace','email'=>'ada@example.test','phone'=>'+61 3 7058 1446','domain'=>'example.com.au','role'=>'marketing','revenue_range'=>'1m_5m','dapem_event_id'=>$nid(0x30),'dapem_analytics_consent'=>'granted','dapem_path'=>'/','landing_page'=>'/','branch'=>''];
  $ar = aikxContact($au,[],[],$cap2,$track,$dir);
  check($ar[0]===200 && $ar[1]['accepted'],'Audit requests are accepted');
  check($subjects[0]==='Free audit request' && $replies[0]==='ada@example.test','Audit subject and Reply-To');
  foreach(['Name: Ada Lovelace','Email: ada@example.test','Phone: +61 3 7058 1446','Domain name: example.com.au','Role: Marketing manager or team','Annual revenue: $1M–$5M','Source URL: https://aikonx.com.au/','Page: Homepage audit popup'] as $line) check(strpos($abodies[0],$line)!==false,'Audit email has '.$line);
  check(end($events)['formId']==='audit-popup' && end($events)['path']==='/','Audit tracking event uses formId audit-popup and path /');
  $nr = $au; $nr['dapem_event_id']=$nid(0x31); unset($nr['revenue_range']); aikxContact($nr,[],[],$cap2,$track,$dir);
  check(strpos(end($abodies),'Annual revenue: Not provided')!==false,'Missing revenue is Not provided');
  $m2 = $mailCount;
  foreach(['role'=>'bogus','revenue_range'=>'bogus','phone'=>'abc','first_name'=>'','last_name'=>'','domain'=>'nodot','email'=>'bad'] as $k=>$v) { $x=$au; $x['dapem_event_id']=$nid(0x40+crc32($k)%0x100); $x[$k]=$v; check(aikxContact($x,[],[],$send,$track,$dir)[0]===422,'Audit rejects invalid '.$k); }
  $x=$au; $x['dapem_event_id']=$nid(0x38); unset($x['role']); check(aikxContact($x,[],[],$send,$track,$dir)[0]===422,'Audit requires a role');
  check($mailCount===$m2,'Rejected audit requests send no mail');
  $x=$au; $x['dapem_event_id']=$nid(0x39); $x['bot-field']='bot'; check(aikxContact($x,[],[],$send,$track,$dir)[1]['accepted']===false,'Audit honeypot is ignored');
  $x=$au; $x['dapem_event_id']=$nid(0x3a); $x['first_name']="Ada\r\nBcc: z@example.test"; $ab = count($abodies); aikxContact($x,[],[],$cap2,$track,$dir);
  check(!preg_match('/^Bcc:/m',$abodies[$ab]),'Audit names cannot inject headers');
  echo "Sample enquiry email body:\n----\n".$qb."\n----\n";
  echo "Contact acceptance, consent, deduplication, collector retries and PII isolation pass.\n";
} finally {
  foreach(glob($dir.'/*.json')?:[] as $file) unlink($file);
  if(is_dir($dir)) rmdir($dir);
}
