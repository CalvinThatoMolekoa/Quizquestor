<?php
require_once __DIR__ . '/db.php';
header('Content-Type: application/json');

function jres($arr){ echo json_encode($arr); exit; }
function req($key,$src){ return isset($src[$key]) ? $src[$key] : null; }

try {
  $pdo = get_pdo();
  $payload = json_decode(file_get_contents('php://input'), true) ?? [];
  $action = $payload['action'] ?? '';

  switch ($action) {
    case 'create_quiz': {
      $title = trim(req('title',$payload) ?? '');
      $theme = trim(req('theme',$payload) ?? '');
      if ($title==='') jres(['ok'=>false,'error'=>'Title required']);
      $stmt = $pdo->prepare("INSERT INTO quizzes (title, theme) VALUES (?,?)");
      $stmt->execute([$title, $theme]);
      jres(['ok'=>true,'id'=>$pdo->lastInsertId()]);
    }

    case 'add_round': {
      $quiz_id = intval(req('quiz_id',$payload));
      $name = trim(req('name',$payload) ?? '');
      $time = max(5, intval(req('time_limit_sec',$payload) ?? 30));
      if(!$quiz_id || $name==='') jres(['ok'=>false,'error'=>'quiz_id and name required']);
      $stmt=$pdo->prepare("INSERT INTO rounds (quiz_id, name, time_limit_sec) VALUES (?,?,?)");
      $stmt->execute([$quiz_id,$name,$time]);
      jres(['ok'=>true,'id'=>$pdo->lastInsertId()]);
    }

    case 'add_question': {
      $round_id = intval(req('round_id',$payload));
      $text = trim(req('question_text',$payload) ?? '');
      $difficulty = req('difficulty',$payload) ?? 'Easy';
      $qtype = req('qtype',$payload) ?? 'MCQ';
      $options = req('options',$payload) ?? [];
      $correct = req('correct_answer',$payload) ?? '';
      if(!$round_id || $text==='') jres(['ok'=>false,'error'=>'round_id and question_text required']);
      if(!in_array($difficulty, ['Easy','Medium','Hard'])) jres(['ok'=>false,'error'=>'Invalid difficulty']);
      if(!in_array($qtype, ['MCQ','OPEN'])) jres(['ok'=>false,'error'=>'Invalid qtype']);
      $opt_json = $qtype==='MCQ' ? json_encode(array_values($options)) : null;
      $stmt=$pdo->prepare("INSERT INTO questions (round_id, question_text, difficulty, qtype, options_json, correct_answer) VALUES (?,?,?,?,?,?)");
      $stmt->execute([$round_id,$text,$difficulty,$qtype,$opt_json,$correct]);
      jres(['ok'=>true,'id'=>$pdo->lastInsertId()]);
    }

    case 'add_player': {
      $name = trim(req('name',$payload) ?? '');
      if($name==='') jres(['ok'=>false,'error'=>'name required']);
      $pdo->prepare("INSERT INTO players (name) VALUES (?) ON DUPLICATE KEY UPDATE name=VALUES(name)")->execute([$name]);
      $id = $pdo->lastInsertId();
      if(!$id){
        $id = $pdo->query("SELECT id FROM players WHERE name=".$pdo->quote($name))->fetchColumn();
      }
      jres(['ok'=>true,'id'=>$id]);
    }

    case 'record_score': { 
      $quiz_id = intval(req('quiz_id',$payload));
      $player_name = trim(req('player_name',$payload) ?? '');
      $delta = intval(req('delta',$payload) ?? 0);
      if(!$quiz_id || $player_name==='') jres(['ok'=>false,'error'=>'quiz_id and player_name required']);
      $pdo->prepare("INSERT INTO players (name) VALUES (?) ON DUPLICATE KEY UPDATE name=VALUES(name)")->execute([$player_name]);
      $pid = $pdo->lastInsertId();
      if(!$pid) $pid = $pdo->query("SELECT id FROM players WHERE name=".$pdo->quote($player_name))->fetchColumn();
      $pdo->prepare("INSERT INTO scores (quiz_id, player_id, score) VALUES (?,?,0) ON DUPLICATE KEY UPDATE score=score")
          ->execute([$quiz_id,$pid]);
      if($delta!=0){
        $pdo->prepare("UPDATE scores SET score=score+? WHERE quiz_id=? AND player_id=?")->execute([$delta,$quiz_id,$pid]);
      }
      jres(['ok'=>true]);
    }

    case 'set_score': {
      $quiz_id = intval(req('quiz_id',$payload));
      $player_name = trim(req('player_name',$payload) ?? '');
      $score = intval(req('score',$payload) ?? 0);
      if(!$quiz_id || $player_name==='') jres(['ok'=>false,'error'=>'quiz_id and player_name required']);
      $pdo->prepare("INSERT INTO players (name) VALUES (?) ON DUPLICATE KEY UPDATE name=VALUES(name)")->execute([$player_name]);
      $pid = $pdo->lastInsertId();
      if(!$pid) $pid = $pdo->query("SELECT id FROM players WHERE name=".$pdo->quote($player_name))->fetchColumn();
      $pdo->prepare("INSERT INTO scores (quiz_id, player_id, score) VALUES (?,?,0) ON DUPLICATE KEY UPDATE score=VALUES(score)")
          ->execute([$quiz_id,$pid,$score]);
      jres(['ok'=>true]);
    }

    case 'delete_quiz': {
      $quiz_id = intval(req('quiz_id',$payload));
      if(!$quiz_id) jres(['ok'=>false,'error'=>'quiz_id required']);
      $pdo->prepare("DELETE FROM quizzes WHERE id=?")->execute([$quiz_id]);
      jres(['ok'=>true]);
    }

    case 'delete_score': {
      $score_id = intval(req('score_id',$payload) ?? 0);
      $quiz_id = intval(req('quiz_id',$payload) ?? 0);
      $player_name = trim(req('player_name',$payload) ?? '');
      if($score_id){
        $pdo->prepare("DELETE FROM scores WHERE id=?")->execute([$score_id]);
        jres(['ok'=>true]);
      } elseif ($quiz_id && $player_name!=='') {
        $pid = $pdo->query("SELECT id FROM players WHERE name=".$pdo->quote($player_name))->fetchColumn();
        if($pid){
          $pdo->prepare("DELETE FROM scores WHERE quiz_id=? AND player_id=?")->execute([$quiz_id,$pid]);
        }
        jres(['ok'=>true]);
      } else {
        jres(['ok'=>false,'error'=>'Provide score_id or (quiz_id + player_name)']);
      }
    }

    case 'search_scores': {
      $player = trim(req('player_name',$payload) ?? '');
      $date = trim(req('quiz_date',$payload) ?? ''); // YYYY-MM-DD
      $difficulty = trim(req('difficulty',$payload) ?? ''); // Easy/Medium/Hard
      $sql = "SELECT s.id, s.score, s.updated_at, p.name AS player_name, q.id AS quiz_id, q.title, q.theme, q.created_at
              FROM scores s
              JOIN players p ON s.player_id=p.id
              JOIN quizzes q ON s.quiz_id=q.id
              WHERE 1=1";
      $args = [];
      if($player!==''){ $sql .= " AND p.name LIKE ?"; $args[] = '%'.$player.'%'; }
      if($date!==''){ $sql .= " AND DATE(q.created_at) = ?"; $args[] = $date; }
      if(in_array($difficulty, ['Easy','Medium','Hard'])){
        $sql .= " AND EXISTS (
                  SELECT 1 FROM questions qq 
                  JOIN rounds rr ON qq.round_id=rr.id
                  WHERE rr.quiz_id = q.id AND qq.difficulty = ?
                 )";
        $args[] = $difficulty;
      }
      $sql .= " ORDER BY s.score DESC, s.updated_at DESC LIMIT 200";
      $stmt = $pdo->prepare($sql); $stmt->execute($args);
      jres(['ok'=>true,'rows'=>$stmt->fetchAll()]);
    }

    case 'get_leaderboard': {
      $limit = max(1, intval(req('limit',$payload) ?? 20));
      $stmt = $pdo->prepare("SELECT s.score, s.updated_at, p.name AS player_name, q.title AS quiz_title
                             FROM scores s
                             JOIN players p ON s.player_id=p.id
                             JOIN quizzes q ON s.quiz_id=q.id
                             ORDER BY s.score DESC, s.updated_at DESC
                             LIMIT ?");
      $stmt->bindValue(1, $limit, PDO::PARAM_INT);
      $stmt->execute();
      jres(['ok'=>true,'rows'=>$stmt->fetchAll()]);
    }

    case 'get_rounds': {
      $quiz_id = intval(req('quiz_id',$payload));
      $stmt = $pdo->prepare("SELECT id, name, time_limit_sec FROM rounds WHERE quiz_id=? ORDER BY id");
      $stmt->execute([$quiz_id]);
      jres(['ok'=>true,'rounds'=>$stmt->fetchAll()]);
    }

    case 'get_questions': {
      $round_id = intval(req('round_id',$payload));
      $stmt = $pdo->prepare("SELECT id, question_text, qtype, options_json, correct_answer FROM questions WHERE round_id=? ORDER BY id");
      $stmt->execute([$round_id]);
      jres(['ok'=>true,'questions'=>$stmt->fetchAll()]);
    }

    case 'submit_answer': {
      $quiz_id = intval(req('quiz_id',$payload));
      $round_id = intval(req('round_id',$payload));
      $player_name = trim(req('player_name',$payload) ?? '');
      $qid = intval(req('question_id',$payload));
      $answer = trim(req('answer',$payload) ?? '');

      $s = $pdo->prepare("SELECT q.qtype, q.correct_answer FROM questions q WHERE q.id=?");
      $s->execute([$qid]); $q = $s->fetch();
      if(!$q) jres(['ok'=>false,'error'=>'Invalid question']);

      $correct = false;
      if($q['qtype']==='MCQ') $correct = (strcasecmp($q['correct_answer'], $answer)===0);
      else if($q['qtype']==='OPEN') $correct = ($q['correct_answer'] !== '' && strcasecmp($q['correct_answer'], $answer)===0);

      // ensure player & score row
      $pdo->prepare("INSERT INTO players (name) VALUES (?) ON DUPLICATE KEY UPDATE name=VALUES(name)")->execute([$player_name]);
      $pid = $pdo->lastInsertId();
      if(!$pid) $pid = $pdo->query("SELECT id FROM players WHERE name=".$pdo->quote($player_name))->fetchColumn();
      $pdo->prepare("INSERT INTO scores (quiz_id, player_id, score) VALUES (?,?,0) ON DUPLICATE KEY UPDATE score=score")->execute([$quiz_id,$pid]);

      if($correct){
        $pdo->prepare("UPDATE scores SET score=score+1 WHERE quiz_id=? AND player_id=?")->execute([$quiz_id,$pid]);
      }
      jres(['ok'=>true,'correct'=>$correct]);
    }

    default: jres(['ok'=>false,'error'=>'Unknown action']);
  }

} catch (Throwable $e) {
  jres(['ok'=>false,'error'=>$e->getMessage()]);
}
?>