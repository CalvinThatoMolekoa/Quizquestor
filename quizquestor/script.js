async function post(action, data, cb){
  const res = await fetch('api.php', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify(Object.assign({}, data || {}, {action}))
  });
  const json = await res.json().catch(()=>({ok:false,error:'Invalid JSON'}));
  if (cb) cb(json);
  return json;
}
function gid(id){ return document.getElementById(id); }
