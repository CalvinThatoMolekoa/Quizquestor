<?php
require_once __DIR__ . '/db.php';
$pdo = get_pdo();
$quizzes = $pdo->query("SELECT * FROM quizzes ORDER BY created_at DESC")->fetchAll();
$rounds = $pdo->query("SELECT r.*, q.title AS quiz_title FROM rounds r JOIN quizzes q ON r.quiz_id=q.id ORDER BY r.id DESC")->fetchAll();
function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>QuizQuestor • Admin</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
  <header class="flex-sb">
    <h1>🧭 QuizQuestor — Admin Dashboard</h1>
    <nav>
      <a class="btn" href="play.php">🎮 Play Game</a>
    </nav>
  </header>

  <div class="grid">
    <section class="card">
      <h2>Create Quiz</h2>
      <label>Title</label><input id="q_title">
      <label>Theme</label><input id="q_theme">
      <button class="btn" onclick="createQuiz()">Create</button>
    </section>

    <section class="card">
      <h2>Add Round</h2>
      <label>Quiz</label>
      <select id="r_quiz">
        <?php foreach($quizzes as $q): ?>
          <option value="<?= (int)$q['id'] ?>"><?= h($q['title']) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Round Name</label><input id="r_name">
      <label>Time Limit (sec)</label><input id="r_time" type="number" min="5" value="30">
      <button class="btn" onclick="addRound()">Add Round</button>
    </section>

    <section class="card span-2">
      <h2>Add Question</h2>
      <label>Round</label>
      <select id="qq_round">
        <?php foreach($rounds as $r): ?>
          <option value="<?= (int)$r['id'] ?>">[<?= (int)$r['quiz_id'] ?>] <?= h($r['quiz_title']) ?> → <?= h($r['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <div class="row">
        <div>
          <label>Difficulty</label>
          <select id="qq_diff">
            <option>Easy</option><option>Medium</option><option>Hard</option>
          </select>
        </div>
        <div>
          <label>Type</label>
          <select id="qq_type" onchange="toggleOptions()">
            <option>MCQ</option><option>OPEN</option>
          </select>
        </div>
      </div>
      <label>Question Text</label><textarea id="qq_text" rows="3"></textarea>
      <div id="mcq_opts">
        <label>MCQ Options (one per line)</label><textarea id="qq_opts" rows="3"></textarea>
        <label>Correct Answer (text must match one option)</label><input id="qq_correct">
      </div>
      <div id="open_opts" style="display:none">
        <label>Expected Answer</label><input id="qq_correct_open">
      </div>
      <button class="btn" onclick="addQuestion()">Add Question</button>
    </section>

    <section class="card">
      <h2>Record / Set Score</h2>
      <label>Quiz</label>
      <select id="s_quiz">
        <?php foreach($quizzes as $q): ?>
          <option value="<?= (int)$q['id'] ?>"><?= h($q['title']) ?></option>
        <?php endforeach; ?>
      </select>
      <label>Player Name</label><input id="s_player">
      <div class="row">
        <div>
          <label>Delta (+/-)</label><input id="s_delta" type="number" value="1">
          <button class="btn" onclick="recordScore()">Apply Delta</button>
        </div>
        <div>
          <label>Set Score</label><input id="s_set" type="number" value="0">
          <button class="btn" onclick="setScore()">Set</button>
        </div>
      </div>
    </section>

    <section class="card span-2">
      <h2>Search Scores</h2>
      <div class="row">
        <div><label>Player</label><input id="f_player"></div>
        <div><label>Quiz Date</label><input id="f_date" type="date"></div>
        <div>
          <label>Difficulty</label>
          <select id="f_diff"><option value="">Any</option><option>Easy</option><option>Medium</option><option>Hard</option></select>
        </div>
      </div>
      <button class="btn" onclick="searchScores()">Search</button>
      <table id="results"><thead><tr><th>Player</th><th>Quiz</th><th>Score</th><th>Updated</th></tr></thead><tbody></tbody></table>
    </section>

    <section class="card span-2">
      <h2>Leaderboard (Top 20)</h2>
      <table id="board"><thead><tr><th>Player</th><th>Quiz</th><th>Score</th><th>Updated</th></tr></thead><tbody></tbody></table>
    </section>

    <section class="card">
      <h2>Delete Data</h2>
      <label>Quiz ID</label><input id="d_quiz" type="number">
      <button class="btn danger" onclick="deleteQuiz()">Delete Quiz</button>
      <hr>
      <label>Score ID</label><input id="d_score" type="number">
      <button class="btn danger" onclick="deleteScore()">Delete Score</button>
    </section>
  </div>
</div>

<script src="script.js"></script>
<script>
function toggleOptions(){
  const t=document.getElementById('qq_type').value;
  document.getElementById('mcq_opts').style.display = (t==='MCQ'?'block':'none');
  document.getElementById('open_opts').style.display = (t==='OPEN'?'block':'none');
}
setInterval(loadBoard, 5000); 

function createQuiz(){
  post('create_quiz',{title:gid('q_title').value, theme:gid('q_theme').value}, ()=>location.reload());
}
function addRound(){
  post('add_round',{quiz_id:gid('r_quiz').value,name:gid('r_name').value,time_limit_sec:gid('r_time').value}, ()=>location.reload());
}
function addQuestion(){
  const type=gid('qq_type').value;
  const payload={
    round_id: gid('qq_round').value,
    question_text: gid('qq_text').value,
    difficulty: gid('qq_diff').value,
    qtype: type,
    options: type==='MCQ' ? gid('qq_opts').value.split('\n').filter(Boolean) : [],
    correct_answer: type==='MCQ' ? gid('qq_correct').value : gid('qq_correct_open').value
  };
  post('add_question', payload, ()=>{ gid('qq_text').value=''; gid('qq_opts').value=''; gid('qq_correct').value=''; gid('qq_correct_open').value=''; alert('Question added'); });
}
function recordScore(){ post('record_score',{quiz_id:gid('s_quiz').value, player_name:gid('s_player').value, delta:gid('s_delta').value}, ()=>alert('Applied')); }
function setScore(){ post('set_score',{quiz_id:gid('s_quiz').value, player_name:gid('s_player').value, score:gid('s_set').value}, ()=>alert('Set')); }
function searchScores(){
  post('search_scores',{player_name:gid('f_player').value, quiz_date:gid('f_date').value, difficulty:gid('f_diff').value}, res=>{
    const tb=gid('results').querySelector('tbody'); tb.innerHTML='';
    if(res.ok){ res.rows.forEach(r=>{
      const tr=document.createElement('tr');
      tr.innerHTML=`<td>${r.player_name}</td><td>[${r.quiz_id}] ${r.title}</td><td>${r.score}</td><td>${r.updated_at}</td>`;
      tb.appendChild(tr);
    });}
  });
}
function deleteQuiz(){ post('delete_quiz',{quiz_id:gid('d_quiz').value}, ()=>alert('Quiz deleted')); }
function deleteScore(){ post('delete_score',{score_id:gid('d_score').value}, ()=>alert('Score deleted')); }
function loadBoard(){
  post('get_leaderboard',{limit:20}, res=>{
    const tb=gid('board').querySelector('tbody'); tb.innerHTML='';
    if(res.ok){ res.rows.forEach(r=>{
      const tr=document.createElement('tr');
      tr.innerHTML=`<td>${r.player_name}</td><td>${r.quiz_title}</td><td>${r.score}</td><td>${r.updated_at}</td>`;
      tb.appendChild(tr);
    });}
  });
}
loadBoard();
</script>
</body>
</html>
