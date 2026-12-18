<?php
/**
 * Secret Santa — interface web dans un seul fichier PHP (PHP 7+, aucune extension requise).
 *
 * Lancement :   php -S localhost:8000 secret-santa.php
 * Puis ouvrir : http://localhost:8000
 *
 * - Bouton « Tester le tirage » : exécute le tirage et affiche le résultat. Aucun fichier, aucun ZIP.
 * - Bouton « Générer le ZIP »   : même tirage, téléchargement d'un ZIP avec un fichier par participant.
 */

// ---------- Valeurs par défaut (modifiables ici ou depuis l'interface) ----------
$participants = [
    "User1",
    "User2",
    "User3",
    "User4",
    "User5",
    "User6"
];

// Chaque groupe : personnes qui ne doivent PAS s'offrir de cadeau entre elles
$exclusions = [
    ["User1", "User2"],  // couple
    ["User3", "User4"],  // couple
];

// ---------- Logique métier (commune au TEST et à la GÉNÉRATION) ----------
class SantaException extends Exception {}

// Vrai si l'attribution respecte les exclusions
function isValidAssignment($santa, $recipient, $exclusions) {
    foreach ($exclusions as $group) {
        if (in_array($santa, $group, true) && in_array($recipient, $group, true)) {
            return false;
        }
    }
    return true;
}

// Mélange jusqu'à obtenir un anneau valide (chacun offre au suivant), comme le script d'origine
function createSecretSanta($participants, $exclusions, $maxAttempts = 1000) {
    $attempts = 0;
    while ($attempts < $maxAttempts) {
        $shuffled = $participants;
        shuffle($shuffled);
        $valid = true;
        for ($i = 0; $i < count($shuffled); $i++) {
            $santa = $shuffled[$i];
            $recipient = $shuffled[($i + 1) % count($shuffled)];
            if (!isValidAssignment($santa, $recipient, $exclusions)) {
                $valid = false;
                break;
            }
        }
        if ($valid) {
            return $shuffled;
        }
        $attempts++;
    }
    return null; // aucun tirage valide trouvé
}

// Nom du fichier "[nom]-secret-santa.txt" (caractères interdits remplacés par _)
function safeFilename($name) {
    return preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]/', '_', $name) . '-secret-santa.txt';
}

function lower($s) {
    return function_exists('mb_strtolower') ? mb_strtolower($s, 'UTF-8') : strtolower($s);
}

// Nettoie et valide la liste ; retourne [noms, groupes, avertissements]
function cleanConfig($participants, $exclusions) {
    $names = [];
    foreach ((array)$participants as $p) {
        $p = trim((string)$p);
        if ($p !== '') {
            $names[] = $p;
        }
    }
    if (count($names) === 0) {
        throw new SantaException("La liste des participants est vide.");
    }
    if (count($names) < 2) {
        throw new SantaException("Il faut au moins 2 participants.");
    }
    $seen = [];
    $dups = [];
    foreach ($names as $n) {
        $key = lower(safeFilename($n));
        if (isset($seen[$key])) {
            $dups[] = $n;
        }
        $seen[$key] = true;
    }
    if ($dups) {
        throw new SantaException("Noms en double ou trop proches : " . implode(', ', $dups));
    }

    $groups = [];
    $warnings = [];
    foreach ((array)$exclusions as $g) {
        if (!is_array($g)) {
            continue;
        }
        $members = [];
        foreach ($g as $m) {
            $m = trim((string)$m);
            if ($m !== '') {
                $members[] = $m;
            }
        }
        if (count($members) < 2) {
            continue;
        }
        $unknown = array_diff($members, $names);
        if ($unknown) {
            $warnings[] = "Exclusion ignorée en partie, nom inconnu : " . implode(', ', $unknown);
        }
        $groups[] = $members;
    }
    return [$names, $groups, $warnings];
}

// Fait le tirage ; retourne [résultats, avertissements]. Un résultat = un fichier à produire.
function draw($participants, $exclusions) {
    list($names, $groups, $warnings) = cleanConfig($participants, $exclusions);
    $arrangement = createSecretSanta($names, $groups);
    if ($arrangement === null) {
        throw new SantaException("Impossible de créer un tirage valide avec ces exclusions. "
            . "Réduisez le nombre d'exclusions ou ajoutez des participants.");
    }
    $results = [];
    $count = count($arrangement);
    foreach ($arrangement as $index => $name_of_santa) {
        $recipient = $arrangement[($index + 1) % $count];
        $results[] = [
            'santa'     => $name_of_santa,
            'recipient' => $recipient,
            'filename'  => safeFilename($name_of_santa),
            'content'   => "Hey $name_of_santa, you are the secret Santa of $recipient\n",
        ];
    }
    return [$results, $warnings];
}

// ZIP écrit à la main (sans extension PHP) : un fichier texte par participant
function buildZip($results) {
    $data = '';
    $central = '';
    $count = 0;
    foreach ($results as $r) {
        $name = $r['filename'];
        $content = $r['content'];
        $crc = crc32($content);
        $size = strlen($content);
        $nlen = strlen($name);
        $offset = strlen($data);
        $data .= pack('VvvvvvVVVvv', 0x04034b50, 20, 0x0800, 0, 0, 0x21, $crc, $size, $size, $nlen, 0)
               . $name . $content;
        $central .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 20, 20, 0x0800, 0, 0, 0x21,
                         $crc, $size, $size, $nlen, 0, 0, 0, 0, 0, $offset) . $name;
        $count++;
    }
    $end = pack('VvvvvVVv', 0x06054b50, 0, 0, $count, $count, strlen($central), strlen($data), 0);
    return $data . $central . $end;
}

function jsonOut($code, $payload) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- API : ?action=test  |  ?action=generate ----------
if (isset($_GET['action'])) {
    try {
        $body = json_decode((string)file_get_contents('php://input'), true);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($body)) {
            throw new SantaException("Requête invalide.");
        }
        list($results, $warnings) = draw(
            isset($body['participants']) ? $body['participants'] : [],
            isset($body['exclusions']) ? $body['exclusions'] : []
        );
        if ($_GET['action'] === 'test') {
            // Aperçu : rien n'est écrit sur le disque, aucun ZIP
            jsonOut(200, ['results' => $results, 'warnings' => $warnings]);
        } elseif ($_GET['action'] === 'generate') {
            $zip = buildZip($results);
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="secret-santa.zip"');
            header('Content-Length: ' . strlen($zip));
            header('Cache-Control: no-store');
            echo $zip;
            exit;
        }
        throw new SantaException("Action inconnue.");
    } catch (SantaException $e) {
        jsonOut(400, ['error' => $e->getMessage()]);
    } catch (Throwable $e) {
        jsonOut(500, ['error' => 'Erreur interne : ' . $e->getMessage()]);
    }
}
// ---------- Sinon : l'interface ----------
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Secret Santa</title>
<style>
:root{--bg:#edf1ee;--card:#fff;--ink:#17261f;--muted:#5d6e65;--line:#cfd9d3;--pine:#1f4d3f;--red:#b3262e;--ok:#e3f1e8;--warn:#fff1d6;--err:#fbe4e4}
@media (prefers-color-scheme:dark){:root{--bg:#121a16;--card:#1a2520;--ink:#e6efe9;--muted:#98aaa0;--line:#2c3b34;--pine:#5fae92;--red:#e0555d;--ok:#1d3a2c;--warn:#3d3319;--err:#411c1e}}
*{box-sizing:border-box}
body{margin:0 auto;padding:1.5rem 1rem 3rem;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif;max-width:60rem}
h1{margin:0;font-size:2.4rem;font-weight:800;letter-spacing:-.03em;color:var(--pine)}
header p{margin:.2rem 0 1.5rem;color:var(--muted)}
h2{margin:0 0 .75rem;font-size:1.1rem}
main{display:grid;gap:1rem;grid-template-columns:1fr 1fr}
@media (max-width:700px){main{grid-template-columns:1fr}}
.panel{background:var(--card);border:1px solid var(--line);border-radius:10px;padding:1.1rem}
#results{margin-top:1rem}
.badge{background:var(--pine);color:var(--card);border-radius:99px;padding:0 .55rem;font-size:.8rem;margin-left:.3rem}
.hint{color:var(--muted);font-size:.9rem;margin:0 0 .75rem}
ul{list-style:none;margin:0 0 .75rem;padding:0;display:grid;gap:.4rem}
li,.row{display:flex;gap:.4rem}
input{flex:1;min-width:0;padding:.5rem .65rem;border:1px solid var(--line);border-radius:6px;background:transparent;color:inherit;font:inherit}
button{padding:.55rem 1rem;border:0;border-radius:6px;background:var(--pine);color:var(--card);font:inherit;font-weight:600;cursor:pointer}
button.secondary{background:transparent;color:var(--pine);border:1px solid var(--pine)}
button.icon{background:transparent;color:var(--muted);padding:.4rem .6rem}
button.icon:hover{color:var(--red)}
button.ribbon{background:var(--red);color:#fff}
button:disabled{opacity:.5;cursor:wait}
:focus-visible{outline:3px solid var(--red);outline-offset:2px}
.actions{display:flex;gap:.75rem;flex-wrap:wrap;margin:1.25rem 0}
.actions button{padding:.8rem 1.4rem;font-size:1.05rem}
#notice{padding:.8rem 1rem;border-radius:8px;margin-bottom:1rem;white-space:pre-line}
#notice.error{background:var(--err);border:1px solid var(--red)}
#notice.ok{background:var(--ok);border:1px solid var(--pine)}
#notice.warn{background:var(--warn);border:1px solid #c89b2b}
.hidden{display:none!important}
.scroll{overflow-x:auto}
table{width:100%;border-collapse:collapse}
th,td{text-align:left;padding:.55rem .6rem;border-bottom:1px solid var(--line);vertical-align:top}
th{color:var(--muted);font-weight:600;font-size:.9rem}
td.gift{color:var(--red);font-weight:700}
code{font:.85rem ui-monospace,Consolas,monospace;color:var(--muted)}
</style>
</head>
<body>
<header>
  <h1>Secret Santa</h1>
  <p>Composez la liste, vérifiez le tirage en mode test, puis générez les fichiers.</p>
</header>
<main>
  <section class="panel">
    <h2>Participants <span class="badge" id="count">0</span></h2>
    <ul id="participants"></ul>
    <form id="addParticipant" class="row">
      <input id="newName" placeholder="Nouveau participant" autocomplete="off" required>
      <button class="secondary">Ajouter</button>
    </form>
  </section>
  <section class="panel">
    <h2>Exclusions</h2>
    <p class="hint">Les personnes d'un même groupe ne s'offrent pas de cadeau entre elles (couple, famille…). Séparez les noms par des virgules.</p>
    <ul id="exclusions"></ul>
    <button id="addGroup" class="secondary">Ajouter un groupe</button>
  </section>
</main>
<div class="actions">
  <button id="btnTest">Tester le tirage</button>
  <button id="btnGen" class="ribbon">Générer le ZIP</button>
</div>
<div id="notice" class="hidden" role="alert"></div>
<section id="results" class="panel hidden">
  <h2>Résultat du test</h2>
  <p class="hint">Mode test : aucun fichier n'a été créé. La génération refait un nouveau tirage.</p>
  <div id="table" class="scroll"></div>
</section>
<script>
const DEFAULTS = <?= json_encode(['participants' => array_values($participants), 'exclusions' => array_values($exclusions)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;
const STORE_KEY = "secret-santa-config";
const $ = (s) => document.querySelector(s);
const JSON_HEADERS = { "Content-Type": "application/json" };
let state = DEFAULTS;
try { state = JSON.parse(localStorage.getItem(STORE_KEY)) || DEFAULTS; } catch (e) { state = DEFAULTS; }

function el(tag, props = {}, ...kids) {
  const e = Object.assign(document.createElement(tag), props);
  e.append(...kids);
  return e;
}

function notice(msg, kind = "error") {
  const n = $("#notice");
  n.textContent = msg || "";
  n.className = msg ? kind : "hidden";
}

// La liste est mémorisée dans ce navigateur
function save() {
  try { localStorage.setItem(STORE_KEY, JSON.stringify(state)); } catch (e) {}
}

function row(value, label, onEdit, onDelete) {
  const input = el("input", { value, ariaLabel: label });
  input.onchange = () => onEdit(input.value);
  const del = el("button", { className: "icon", title: "Supprimer", textContent: "✕", type: "button" });
  del.onclick = onDelete;
  return el("li", {}, input, del);
}

function render() {
  $("#count").textContent = state.participants.length;
  $("#participants").replaceChildren(...state.participants.map((name, i) =>
    row(name, "Nom du participant",
      (v) => { state.participants[i] = v.trim(); save(); },
      () => { state.participants.splice(i, 1); save(); render(); })));
  $("#exclusions").replaceChildren(...state.exclusions.map((group, i) =>
    row(group.join(", "), "Groupe d'exclusion",
      (v) => { state.exclusions[i] = v.split(",").map((s) => s.trim()).filter(Boolean); save(); },
      () => { state.exclusions.splice(i, 1); save(); render(); })));
}

function showResults({ results, warnings }) {
  const head = el("tr", {}, ...["Participant", "Offre à", "Fichier qui serait généré"].map((t) => el("th", { textContent: t })));
  const rows = results.map((r) => el("tr", {},
    el("td", { textContent: r.santa }),
    el("td", { className: "gift", textContent: r.recipient }),
    el("td", {}, el("code", { textContent: r.filename }), el("br"), r.content.trim())));
  $("#table").replaceChildren(el("table", {}, head, ...rows));
  $("#results").classList.remove("hidden");
  if (warnings.length) notice(warnings.join("\n"), "warn");
}

async function run(kind) {
  notice("");
  $("#results").classList.add("hidden");
  const buttons = document.querySelectorAll(".actions button");
  buttons.forEach((b) => (b.disabled = true));
  try {
    const res = await fetch("?action=" + kind, { method: "POST", headers: JSON_HEADERS, body: JSON.stringify(state) });
    if (!res.ok) {
      const d = await res.json().catch(() => ({}));
      throw new Error(d.error || "Erreur " + res.status);
    }
    if (kind === "test") return showResults(await res.json());
    const url = URL.createObjectURL(await res.blob());
    el("a", { href: url, download: "secret-santa.zip" }).click();
    URL.revokeObjectURL(url);
    notice("ZIP généré : secret-santa.zip est dans vos téléchargements.", "ok");
  } catch (e) {
    notice(e instanceof TypeError ? "Serveur injoignable. Relancez : php -S localhost:8000 secret-santa.php" : e.message);
  } finally {
    buttons.forEach((b) => (b.disabled = false));
  }
}

$("#addParticipant").onsubmit = (ev) => {
  ev.preventDefault();
  const v = $("#newName").value.trim();
  if (v) { state.participants.push(v); $("#newName").value = ""; save(); render(); }
};
$("#addGroup").onclick = () => { state.exclusions.push([]); render(); };
$("#btnTest").onclick = () => run("test");
$("#btnGen").onclick = () => run("generate");
render();
</script>
</body>
</html>
