<?php
require_once __DIR__ . '/db.php';
$pdo = get_pdo();
$quizzes = $pdo->query("SELECT * FROM quizzes ORDER BY created_at DESC")->fetchAll();
function h($s){ return htmlspecialchars($s ?? '', ENT_QUOTES); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Play QuizQuestor</title>
  <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="container">
  <header class="flex-sb">
    <h1>🎮 Play QuizQuestor</h1>
    <nav><a class="btn" href="index.php">🧭 Admin</a></nav>
  </header>

  <div id="setup" class="card">
    <label>Your Name</label>
    <input id="player_name">
    <label>Select Quiz</label>
    <select id="quiz_id" onchange="loadRounds()">
      <option value="">--Choose Quiz--</option>
      <?php foreach($quizzes as $q): ?>
        <option value="<?= (int)$q['id'] ?>"><?= h($q['title']) ?></option>
      <?php endforeach; ?>
    </select>
    <label>Select Round</label>
    <select id="round_id"></select>
    <button class="btn" onclick="startGame()">Start Game</button>
  </div>

  <div id="game" class="card" style="display:none">
    <h2 id="question_text"></h2>
    <div id="options" class="options"></div>
    <input id="open_answer" style="display:none" placeholder="Type answer...">
    <button class="btn" onclick="submitAnswer()">Submit</button>
    <p id="feedback" class="mt"></p>
    <div class="timers">
      <div><b>Question time left:</b> <span id="timer"></span> sec</div>
      <div><b>Round time left:</b> <span id="round_timer"></span> sec</div>
    </div>
  </div>

  <div id="end" class="card" style="display:none">
    <h2>✅ Round Complete!</h2>
    <a class="btn" href="play.php">Play Again</a>
    <a class="btn" href="index.php">View Leaderboard</a>
  </div>
</div>

<script src="script.js"></script>
<script>
let questions=[], qi=0, player='', quiz=0, round=0;
let timer=0, timerInt=null;
let roundTimeLimit=30, roundTimer=0, roundInt=null;

function loadRounds(){
  const qid=document.getElementById('quiz_id').value;
  if(!qid){document.getElementById('round_id').innerHTML='';return;}
  fetch('api.php',{
    method:'POST',
    headers:{'Content-Type':'application/json'},
    body:JSON.stringify({action:'get_rounds',quiz_id:qid})
  }).then(r=>r.json()).then(res=>{
    const sel=document.getElementById('round_id');
    sel.innerHTML='';
    if(res.ok){
      res.rounds.forEach(r=>{
        const opt=document.createElement('option');
        opt.value=r.id; 
        opt.textContent=r.name+" (Limit: "+r.time_limit_sec+"s)";
        opt.dataset.time=r.time_limit_sec;
        sel.appendChild(opt);
      });
    }
  });
}

function startGame(){
  player=document.getElementById('player_name').value.trim();
  quiz=parseInt(document.getElementById('quiz_id').value);
  const sel=document.getElementById('round_id');
  round=parseInt(sel.value);
  roundTimeLimit=parseInt(sel.options[sel.selectedIndex].dataset.time || "30");
  if(!player||!quiz||!round){alert("Fill all fields");return;}
  post('get_questions',{round_id:round},res=>{
    if(!res.ok||res.questions.length===0){alert("No questions");return;}
    questions=res.questions;qi=0;
    document.getElementById('setup').style.display='none';
    document.getElementById('game').style.display='block';
    startRoundTimer(roundTimeLimit);
    nextQuestion();
  });
}

function nextQuestion(){
  if(qi>=questions.length){ endGame(); return;}
  const q=questions[qi];
  document.getElementById('question_text').innerText=q.question_text;
  const optDiv=document.getElementById('options'); optDiv.innerHTML='';
  document.getElementById('open_answer').style.display=(q.qtype==='OPEN'?'block':'none');
  if(q.qtype==='MCQ'){
    try{ JSON.parse(q.options_json).forEach(o=>{
      const btn=document.createElement('button');
      btn.className='btn ghost';
      btn.innerText=o; btn.onclick=()=>{submitAnswer(o);};
      optDiv.appendChild(btn);
    }); }catch{}
  }
  startQuestionTimer(Math.min(30, roundTimer)); 
}

function startQuestionTimer(sec){
  timer=sec;document.getElementById('timer').innerText=timer;
  clearInterval(timerInt);
  timerInt=setInterval(()=>{timer--;document.getElementById('timer').innerText=timer;if(timer<=0){clearInterval(timerInt);submitAnswer('');}},1000);
}

function startRoundTimer(sec){
  roundTimer=sec;document.getElementById('round_timer').innerText=roundTimer;
  clearInterval(roundInt);
  roundInt=setInterval(()=>{
    roundTimer--;document.getElementById('round_timer').innerText=roundTimer;
    if(roundTimer<=0){clearInterval(roundInt);endGame();}
  },1000);
}

function submitAnswer(ans=null){
  clearInterval(timerInt);
  const q=questions[qi];
  if(ans===null && q.qtype==='OPEN') ans=document.getElementById('open_answer').value;
  post('submit_answer',{quiz_id:quiz,round_id:round,player_name:player,question_id:q.id,answer:ans},res=>{
    document.getElementById('feedback').innerText=res.correct?"✅ Correct!":"❌ Wrong";
    qi++; setTimeout(()=>{document.getElementById('feedback').innerText='';nextQuestion();},800);
  });
}

function endGame(){
  clearInterval(timerInt);
  clearInterval(roundInt);
  document.getElementById('game').style.display='none';
  document.getElementById('end').style.display='block';
}
</script>
</body>
</html>
