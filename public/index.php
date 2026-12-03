<?php
declare(strict_types=1);
require_once __DIR__ . '/security.php';
initSecureSession();
sendSecurityHeaders('text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; img-src 'self' https: data:; script-src 'self' 'unsafe-inline'; connect-src 'self';");

require_once __DIR__ . '/sync_engine.php';
$state = getChelseaState(false);
$csrfToken = getCsrfToken();
$initialJson = json_encode($state, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$currentUserJson = json_encode($_SESSION['user'] ?? null, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$csrfJson = json_encode($csrfToken, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>CHELSEA FC // Command Hub, Scale-O-Meter & Security</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;800&family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --surface: rgba(9, 20, 44, 0.86);
      --royal: #034694;
      --royal-bright: #1d6fe8;
      --gold: #dba111;
      --text: #f8fafc;
      --muted: #94a3b8;
      --border: rgba(56, 114, 206, 0.34);
    }
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
      background:
        radial-gradient(circle at 12% 8%, rgba(3, 70, 148, 0.55), transparent 44%),
        radial-gradient(circle at 88% 12%, rgba(219, 161, 17, 0.18), transparent 38%),
        linear-gradient(180deg, #030711 0%, #061024 55%, #030814 100%);
      color: var(--text);
      font-family: 'Inter', system-ui, sans-serif;
      min-height: 100vh;
      line-height: 1.5;
    }
    .container { max-width: 1360px; margin: 0 auto; padding: 1.5rem; }
    header {
      display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center;
      gap: 1rem; padding: 1.4rem 1.8rem; border-radius: 22px;
      background: linear-gradient(135deg, rgba(3,70,148,0.65), rgba(7,17,38,0.95));
      border: 1px solid var(--border); box-shadow: 0 22px 55px rgba(0, 0, 0, 0.58);
      margin-bottom: 1.5rem;
    }
    .brand { display: flex; align-items: center; gap: 1.1rem; }
    .crest {
      width: 62px; height: 62px; border-radius: 50%;
      background: radial-gradient(circle, #0b5ed7, #034694);
      border: 2px solid var(--gold); display: grid; place-items: center;
      font-family: 'Cinzel', serif; font-weight: 800; font-size: 1.3rem; color: #fff;
      box-shadow: 0 0 24px rgba(219, 161, 17, 0.32);
    }
    h1 { font-family: 'Cinzel', serif; font-size: clamp(1.35rem, 2.5vw, 2rem); letter-spacing: 0.04em; }
    .subtitle { color: var(--gold); font-size: 0.8rem; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; }
    .sync-bar {
      display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;
      background: rgba(3, 10, 24, 0.85); padding: 0.65rem 1rem; border-radius: 999px;
      border: 1px solid var(--border); font-size: 0.8rem;
    }
    .pulse { width: 9px; height: 9px; border-radius: 50%; background: #10b981; animation: pulse 2s infinite; }
    @keyframes pulse {
      0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
      70% { box-shadow: 0 0 0 9px rgba(16, 185, 129, 0); }
      100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
    }
    button.btn {
      background: linear-gradient(135deg, var(--royal), var(--royal-bright));
      color: #fff; border: 1px solid rgba(255,255,255,0.2);
      padding: 0.48rem 0.95rem; border-radius: 999px; font-weight: 600; cursor: pointer;
    }
    button.btn-gold {
      background: linear-gradient(135deg, #b68309, var(--gold));
      color: #050a14; border: none; padding: 0.55rem 1.05rem; border-radius: 10px; font-weight: 700; cursor: pointer;
    }
    .tabs { display: flex; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
    .tab {
      background: var(--surface); color: var(--muted); border: 1px solid var(--border);
      padding: 0.62rem 1.15rem; border-radius: 12px; font-weight: 600; cursor: pointer;
    }
    .tab.active, .tab:hover {
      background: linear-gradient(135deg, var(--royal), #072b61);
      color: #fff; border-color: var(--gold);
    }
    .section-hero {
      position: relative; height: 185px; border-radius: 18px; overflow: hidden;
      border: 1px solid var(--border); margin-bottom: 1.35rem;
      box-shadow: 0 16px 36px rgba(0, 0, 0, 0.45);
    }
    .section-hero img { width: 100%; height: 100%; object-fit: cover; filter: brightness(0.55) saturate(1.15); }
    .section-hero-overlay {
      position: absolute; inset: 0; padding: 1.25rem 1.5rem;
      background: linear-gradient(90deg, rgba(3, 8, 20, 0.92) 0%, rgba(3, 70, 148, 0.48) 60%, rgba(3, 8, 20, 0.35) 100%);
      display: flex; flex-direction: column; justify-content: flex-end;
    }
    .section-hero-tag { font-size: 0.72rem; text-transform: uppercase; letter-spacing: 0.14em; color: var(--gold); font-weight: 700; }
    .section-hero-title { font-family: 'Cinzel', serif; font-size: 1.45rem; color: #fff; }
    .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
    .kpi { background: var(--surface); border: 1px solid var(--border); border-radius: 16px; padding: 1.15rem 1.3rem; }
    .kpi-label { color: var(--muted); font-size: 0.74rem; text-transform: uppercase; letter-spacing: 0.08em; }
    .kpi-val { font-size: 1.5rem; font-weight: 800; margin-top: 0.2rem; font-family: 'JetBrains Mono', monospace; }
    .kpi-sub { font-size: 0.8rem; color: var(--gold); margin-top: 0.25rem; }
    .grid-2 { display: grid; grid-template-columns: 1.25fr 1fr; gap: 1.25rem; }
    @media (max-width: 960px) { .grid-2 { grid-template-columns: 1fr; } }
    .card { background: var(--surface); border: 1px solid var(--border); border-radius: 18px; padding: 1.35rem; margin-bottom: 1.25rem; }
    .card h2 {
      font-family: 'Cinzel', serif; font-size: 1.08rem; color: var(--gold);
      margin-bottom: 1rem; display: flex; justify-content: space-between; align-items: center;
    }
    table { width: 100%; border-collapse: collapse; font-size: 0.86rem; }
    th { text-align: left; color: var(--muted); font-weight: 600; padding: 0.55rem 0.45rem; border-bottom: 1px solid var(--border); }
    td { padding: 0.62rem 0.45rem; border-bottom: 1px solid rgba(56,114,206,0.14); }
    tr.chelsea-row { background: rgba(3, 70, 148, 0.35); font-weight: 700; }
    .badge {
      display: inline-block; padding: 0.16rem 0.52rem; border-radius: 6px;
      font-weight: 700; font-size: 0.74rem; font-family: 'JetBrains Mono', monospace;
    }
    .W { background: rgba(16,185,129,0.2); color: #34d399; border: 1px solid rgba(16,185,129,0.4); }
    .D { background: rgba(245,158,11,0.2); color: #fbbf24; border: 1px solid rgba(245,158,11,0.4); }
    .L { background: rgba(239,68,68,0.2); color: #f87171; border: 1px solid rgba(239,68,68,0.4); }
    .scale-card {
      padding: 1rem 1.1rem; border-radius: 14px;
      background: rgba(4, 11, 26, 0.72); border: 1px solid rgba(56, 114, 206, 0.25);
      margin-bottom: 0.85rem;
    }
    .scale-top { display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; }
    .scale-tier {
      font-family: 'JetBrains Mono', monospace; font-size: 0.76rem; font-weight: 700;
      padding: 0.22rem 0.6rem; border-radius: 999px; border: 1px solid currentColor;
    }
    .scale-track {
      width: 100%; height: 10px; border-radius: 999px; overflow: hidden;
      background: rgba(148, 163, 184, 0.18); margin: 0.65rem 0 0.45rem;
    }
    .scale-fill { height: 100%; border-radius: 999px; transition: width 0.35s ease; }
    .news-item {
      padding: 0.9rem; border-radius: 12px; background: rgba(4, 11, 26, 0.68);
      border: 1px solid rgba(56,114,206,0.2); margin-bottom: 0.75rem;
    }
    .news-item a { color: #fff; text-decoration: none; font-weight: 700; font-size: 0.94rem; }
    .news-item a:hover { color: var(--gold); }
    .news-meta { font-size: 0.74rem; color: var(--gold); margin-top: 0.25rem; }
    .news-desc { font-size: 0.82rem; color: var(--muted); margin-top: 0.35rem; }
    .timeline-item { border-left: 2px solid var(--gold); padding-left: 1rem; margin-bottom: 1rem; }
    .timeline-year { font-family: 'JetBrains Mono', monospace; color: var(--gold); font-weight: 700; }
    .trophy-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.9rem; }
    .trophy-box {
      background: linear-gradient(145deg, rgba(3,70,148,0.35), rgba(6,14,32,0.9));
      border: 1px solid rgba(219,161,17,0.35); border-radius: 14px; padding: 1rem;
    }
    .trophy-count { font-size: 1.75rem; font-weight: 800; color: var(--gold); font-family: 'JetBrains Mono', monospace; }
    .field { display: flex; flex-direction: column; gap: 0.35rem; margin-bottom: 0.85rem; }
    .field label { font-size: 0.8rem; color: var(--muted); }
    .field input, .field select {
      background: rgba(4, 11, 26, 0.9); color: #fff; border: 1px solid var(--border);
      padding: 0.6rem 0.75rem; border-radius: 10px; font-size: 0.9rem;
    }
    .msg { font-size: 0.85rem; margin-top: 0.5rem; color: var(--gold); }
    .hidden { display: none; }
    footer { text-align: center; color: var(--muted); font-size: 0.8rem; padding: 1.5rem 0 0.5rem; }
  </style>
</head>
<body>
  <div class="container">
    <header>
      <div class="brand">
        <div class="crest">CFC</div>
        <div>
          <div class="subtitle">Est. 1905 · Stamford Bridge · Scale-O-Meter · CSRF & SSL Hardened · MIT</div>
          <h1>CHELSEA FC COMMAND HUB</h1>
        </div>
      </div>
      <div class="sync-bar">
        <span class="pulse"></span>
        <span>Sync: <strong id="sync-time">--</strong></span>
        <button id="sync-btn" class="btn" onclick="triggerSync(true)">Fetch Latest</button>
        <span id="user-badge" style="color:var(--gold);font-weight:700;">Guest</span>
      </div>
    </header>

    <div class="kpi-grid">
      <div class="kpi"><div class="kpi-label">Live League Standing</div><div class="kpi-val" id="kpi-pos">--</div><div class="kpi-sub" id="kpi-record">Fetching live table...</div></div>
      <div class="kpi"><div class="kpi-label">Latest Completed Match</div><div class="kpi-val" id="kpi-last-score">--</div><div class="kpi-sub" id="kpi-last-meta">Fetching latest result...</div></div>
      <div class="kpi"><div class="kpi-label">Next Scheduled Fixture</div><div class="kpi-val" id="kpi-next-match" style="font-size:1.15rem;">--</div><div class="kpi-sub" id="kpi-next-meta">Fetching schedule...</div></div>
      <div class="kpi"><div class="kpi-label">Scale-O-Meter Peak</div><div class="kpi-val" id="kpi-scale-peak" style="font-size:1.25rem;">--</div><div class="kpi-sub" id="kpi-scale-sub">Hard → Extreme ranking</div></div>
    </div>

    <nav class="tabs">
      <button class="tab active" onclick="switchTab('matchday', this)">Results & Fixtures</button>
      <button class="tab" onclick="switchTab('scale', this)">Scale-O-Meter</button>
      <button class="tab" onclick="switchTab('table', this)">League Table</button>
      <button class="tab" onclick="switchTab('squad', this)">Squad Roster</button>
      <button class="tab" onclick="switchTab('news', this)">Live News Wire</button>
      <button class="tab" onclick="switchTab('history', this)">History & Trophies</button>
      <button class="tab" onclick="switchTab('account', this)">Fan Account (DB)</button>
    </nav>

    <section id="tab-matchday">
      <div class="section-hero">
        <img id="hero-matchday" alt="Stamford Bridge matchday view" />
        <div class="section-hero-overlay">
          <div class="section-hero-tag">Matchday Telemetry · SW6</div>
          <div class="section-hero-title">Results, Upcoming Fixtures &amp; Live Form</div>
        </div>
      </div>
      <div class="grid-2">
        <div class="card"><h2><span>Fetched Results</span><span style="font-size:0.75rem;color:var(--muted);">Live Sports Feed</span></h2><table><thead><tr><th>Date</th><th>Match</th><th>Score</th><th>Res</th></tr></thead><tbody id="results-body"></tbody></table></div>
        <div>
          <div class="card"><h2><span>Upcoming Fixtures</span><span style="font-size:0.75rem;color:var(--muted);">Auto-Updated</span></h2><table><thead><tr><th>Kickoff</th><th>Fixture</th><th>Venue</th></tr></thead><tbody id="fixtures-body"></tbody></table></div>
          <div class="card"><h2><span>Latest Headlines</span><span style="font-size:0.72rem;color:var(--muted);">Multi-RSS</span></h2><div id="news-preview"></div></div>
        </div>
      </div>
    </section>

    <section id="tab-scale" class="hidden">
      <div class="section-hero">
        <img id="hero-scale" alt="Stamford Bridge pitch and stands" />
        <div class="section-hero-overlay">
          <div class="section-hero-tag">Hard → Extreme Difficulty Index</div>
          <div class="section-hero-title">Upcoming Fixture Scale-O-Meter</div>
        </div>
      </div>
      <div class="card">
        <h2><span>Upcoming Opponents Ranked Hard → Extreme</span><span style="font-size:0.75rem;color:var(--muted);">Opponent Rank · Points · GD · Venue</span></h2>
        <div id="scale-meter-list"></div>
      </div>
    </section>

    <section id="tab-table" class="hidden">
      <div class="section-hero">
        <img id="hero-table" alt="Stamford Bridge West Stand" />
        <div class="section-hero-overlay">
          <div class="section-hero-tag">Division Standings</div>
          <div class="section-hero-title">Live League Table</div>
        </div>
      </div>
      <div class="card"><h2><span>Live League Standings</span><span style="font-size:0.75rem;color:var(--muted);">Full Table</span></h2><table><thead><tr><th>#</th><th>Club</th><th>P</th><th>W</th><th>D</th><th>L</th><th>GF</th><th>GA</th><th>GD</th><th>PTS</th></tr></thead><tbody id="table-body"></tbody></table></div>
    </section>

    <section id="tab-squad" class="hidden">
      <div class="section-hero">
        <img id="hero-squad" alt="Football stadium pitch" />
        <div class="section-hero-overlay">
          <div class="section-hero-tag">First-Team Roster</div>
          <div class="section-hero-title">Squad &amp; Season Output</div>
        </div>
      </div>
      <div class="card"><h2><span>Live First-Team Squad &amp; Season Stats</span><span style="font-size:0.75rem;color:var(--muted);">Live Roster</span></h2><table><thead><tr><th>#</th><th>Player</th><th>Pos</th><th>Age</th><th>Apps</th><th>Goals</th><th>Assists</th></tr></thead><tbody id="squad-body"></tbody></table></div>
    </section>

    <section id="tab-news" class="hidden">
      <div class="section-hero">
        <img id="hero-news" alt="Fulham Broadway London" />
        <div class="section-hero-overlay">
          <div class="section-hero-tag">Dispatches &amp; Press</div>
          <div class="section-hero-title">Live Chelsea News Wire</div>
        </div>
      </div>
      <div class="card"><h2><span>Live Chelsea News Wire</span><span style="font-size:0.75rem;color:var(--muted);">BBC · Sky Sports · Google News</span></h2><div id="news-full"></div></div>
    </section>

    <section id="tab-history" class="hidden">
      <div class="section-hero">
        <img id="hero-history" alt="Stamford Bridge heritage" />
        <div class="section-hero-overlay">
          <div class="section-hero-tag">Since 1905</div>
          <div class="section-hero-title">Honours, Chronicle &amp; Club Icons</div>
        </div>
      </div>
      <div class="card"><h2><span>Stamford Bridge Trophy Cabinet</span><span style="font-size:0.75rem;color:var(--muted);">31 Major Honours</span></h2><div class="trophy-grid" id="trophy-grid"></div></div>
      <div class="grid-2">
        <div class="card"><h2><span>Chelsea FC Chronicle (1905–Present)</span></h2><div id="history-list"></div></div>
        <div class="card"><h2><span>Hall of Stamford Bridge Legends</span></h2><div id="legends-list"></div></div>
      </div>
    </section>

    <section id="tab-account" class="hidden">
      <div class="section-hero">
        <img id="hero-account" alt="Stamford Bridge bowl" />
        <div class="section-hero-overlay">
          <div class="section-hero-tag">CSRF-Protected Session + MySQL</div>
          <div class="section-hero-title">Supporter Account Portal</div>
        </div>
      </div>
      <div id="auth-session-card" class="card hidden"><h2><span>Active Fan Profile</span></h2><p id="session-details" style="margin-bottom:1rem;"></p><button class="btn" onclick="logoutUser()">Sign Out</button></div>
      <div id="auth-forms" class="grid-2">
        <div class="card"><h2><span>Sign In (MySQL `chelsea_users`)</span></h2><form onsubmit="submitLogin(event)"><div class="field"><label>Username or Email</label><input id="login-identity" required /></div><div class="field"><label>Password</label><input id="login-password" type="password" required /></div><button type="submit" class="btn-gold">Sign In</button><div id="login-msg" class="msg"></div></form></div>
        <div class="card"><h2><span>Register Supporter Account</span></h2><form onsubmit="submitRegister(event)"><div class="field"><label>Username</label><input id="reg-username" required /></div><div class="field"><label>Email</label><input id="reg-email" type="email" required /></div><div class="field"><label>Password (min 8 chars)</label><input id="reg-password" type="password" minlength="8" required /></div><div class="field"><label>Favorite Era</label><select id="reg-era"><option>1905–1971 Early &amp; Cup Glory</option><option>1997–2003 Continental Bridge</option><option selected>2004–2021 Golden Era</option><option>2025–Present Modern Era</option></select></div><button type="submit" class="btn">Create Account</button><div id="reg-msg" class="msg"></div></form></div>
      </div>
    </section>

    <footer>Carefree · Live-Fetched Match, Scale-O-Meter, Table, Roster, RSS &amp; MySQL DB · CSRF &amp; SSL Protected · MIT License</footer>
  </div>

  <script>
    let state = <?= $initialJson ?>;
    let currentUser = <?= $currentUserJson ?>;
    let csrfToken = <?= $csrfJson ?>;
    const esc = s => String(s ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));

    function applySectionMedia() {
      const media = state.media || {};
      const map = {
        'hero-matchday': media.matchday,
        'hero-scale': media.scale,
        'hero-table': media.table,
        'hero-squad': media.squad,
        'hero-news': media.news,
        'hero-history': media.history,
        'hero-account': media.account
      };
      for (const [id, url] of Object.entries(map)) {
        const el = document.getElementById(id);
        if (el && url) el.src = url;
      }
    }

    function renderAuth() {
      const badge = document.getElementById('user-badge');
      const card = document.getElementById('auth-session-card');
      const forms = document.getElementById('auth-forms');
      const details = document.getElementById('session-details');
      if (currentUser) {
        badge.textContent = `@${currentUser.username}`;
        card.classList.remove('hidden');
        forms.classList.add('hidden');
        details.textContent = `Signed in as ${currentUser.username} (${currentUser.email}) — Era: ${currentUser.favorite_era}`;
      } else {
        badge.textContent = 'Guest';
        card.classList.add('hidden');
        forms.classList.remove('hidden');
      }
    }

    function renderScaleMeter() {
      const list = state.scale_meter || [];
      const peakEl = document.getElementById('kpi-scale-peak');
      const subEl = document.getElementById('kpi-scale-sub');
      if (list.length > 0) {
        const hardest = [...list].sort((a, b) => (b.scale?.scale_score || 0) - (a.scale?.scale_score || 0))[0];
        if (hardest?.scale) {
          peakEl.textContent = `${hardest.scale.scale_score}/10 · ${hardest.scale.tier}`;
          subEl.textContent = `Peak test: vs ${hardest.scale.opponent}`;
        }
      }

      document.getElementById('scale-meter-list').innerHTML = list.map(item => {
        const sc = item.scale || {};
        const color = sc.color || '#38bdf8';
        const pct = Math.min(100, Math.max(10, Number(sc.scale_pct || 60)));
        return `
          <div class="scale-card" style="border-left: 4px solid ${esc(color)};">
            <div class="scale-top">
              <div>
                <strong>${esc(item.home)}</strong> vs <strong>${esc(item.away)}</strong>
                <div style="font-size:0.78rem;color:var(--muted);">${esc(item.date)} · ${esc(item.venue)}</div>
              </div>
              <div style="display:flex;align-items:center;gap:0.55rem;">
                <span style="font-family:'JetBrains Mono',monospace;font-weight:700;color:${esc(color)};">${esc(sc.scale_score)} / 10</span>
                <span class="scale-tier" style="color:${esc(color)};">${esc(sc.tier)}</span>
              </div>
            </div>
            <div class="scale-track">
              <div class="scale-fill" style="width:${pct}%;background:${esc(color)};"></div>
            </div>
            <div style="font-size:0.8rem;color:var(--muted);">${esc(sc.rationale || '')}</div>
          </div>
        `;
      }).join('') || '<div class="scale-card">No upcoming fixtures available to rank yet.</div>';
    }

    function renderAll() {
      applySectionMedia();
      renderAuth();
      renderScaleMeter();
      const tel = state.telemetry || {};
      document.getElementById('sync-time').textContent = tel.last_sync_utc || 'Synced';

      const ch = state.standings?.chelsea;
      if (ch) {
        document.getElementById('kpi-pos').textContent = `#${ch.rank} · ${ch.points} PTS`;
        document.getElementById('kpi-record').textContent = `${ch.played}P: ${ch.won}W ${ch.drawn}D ${ch.lost}L (GD ${ch.gd})`;
      }

      const last = (state.results || [])[0];
      if (last) {
        document.getElementById('kpi-last-score').textContent = `${last.score} (${last.outcome})`;
        document.getElementById('kpi-last-meta').textContent = `${last.home} vs ${last.away} · ${last.date}`;
      }

      const next = (state.fixtures || [])[0];
      if (next) {
        document.getElementById('kpi-next-match').textContent = `${next.home} vs ${next.away}`;
        document.getElementById('kpi-next-meta').textContent = `${next.date} · ${next.venue}`;
      }

      document.getElementById('results-body').innerHTML = (state.results || []).map(r => `
        <tr>
          <td style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;">${esc(r.date)}</td>
          <td><strong>${esc(r.home)}</strong> vs <strong>${esc(r.away)}</strong><br><span style="font-size:0.73rem;color:var(--muted);">${esc(r.comp)}</span></td>
          <td style="font-family:'JetBrains Mono',monospace;font-weight:700;">${esc(r.score)}</td>
          <td><span class="badge ${esc(r.outcome)}">${esc(r.outcome)}</span></td>
        </tr>
      `).join('') || '<tr><td colspan="4">No completed matches returned yet.</td></tr>';

      document.getElementById('fixtures-body').innerHTML = (state.fixtures || []).slice(0, 6).map(f => `
        <tr>
          <td style="font-family:'JetBrains Mono',monospace;font-size:0.78rem;">${esc(f.date)}</td>
          <td><strong>${esc(f.home)}</strong> vs <strong>${esc(f.away)}</strong><br><span style="font-size:0.72rem;color:${esc(f.scale?.color || 'var(--gold)')};font-weight:700;">Scale: ${esc(f.scale?.tier || '')} (${esc(f.scale?.scale_score || '')}/10)</span></td>
          <td>${esc(f.venue)}</td>
        </tr>
      `).join('') || '<tr><td colspan="3">No upcoming fixtures returned yet.</td></tr>';

      document.getElementById('table-body').innerHTML = (state.standings?.table || []).map(t => `
        <tr class="${t.is_chelsea ? 'chelsea-row' : ''}">
          <td>${esc(t.rank)}</td><td>${esc(t.team)}</td><td>${esc(t.played)}</td><td>${esc(t.won)}</td>
          <td>${esc(t.drawn)}</td><td>${esc(t.lost)}</td><td>${esc(t.gf)}</td><td>${esc(t.ga)}</td>
          <td>${esc(t.gd)}</td><td><strong>${esc(t.points)}</strong></td>
        </tr>
      `).join('') || '<tr><td colspan="10">Standings unavailable.</td></tr>';

      document.getElementById('squad-body').innerHTML = (state.squad || []).map(p => `
        <tr>
          <td style="font-family:'JetBrains Mono',monospace;color:var(--gold);font-weight:700;">#${esc(p.number)}</td>
          <td><strong>${esc(p.name)}</strong></td><td>${esc(p.pos)}</td><td>${esc(p.age || '-')}</td>
          <td>${esc(p.apps)}</td><td><strong>${esc(p.goals)}</strong></td><td>${esc(p.assists)}</td>
        </tr>
      `).join('') || '<tr><td colspan="7">Squad unavailable.</td></tr>';

      const renderNews = list => list.map(n => `
        <div class="news-item">
          <a href="${esc(n.url)}" target="_blank" rel="noopener noreferrer">${esc(n.title)}</a>
          <div class="news-meta">${esc(n.source)} · ${esc(n.published)}</div>
          <div class="news-desc">${esc(n.summary)}</div>
        </div>
      `).join('') || '<div class="news-item">No live RSS headlines available right now.</div>';

      document.getElementById('news-preview').innerHTML = renderNews((state.news || []).slice(0, 4));
      document.getElementById('news-full').innerHTML = renderNews(state.news || []);

      document.getElementById('trophy-grid').innerHTML = (state.trophies || []).map(t => `
        <div class="trophy-box">
          <div class="trophy-count">${esc(t.count)}×</div>
          <div style="font-weight:700;margin:0.2rem 0;">${esc(t.title)}</div>
          <div style="font-size:0.78rem;color:var(--muted);">${esc(t.years)}</div>
        </div>
      `).join('');

      document.getElementById('history-list').innerHTML = (state.history || []).map(h => `
        <div class="timeline-item">
          <div class="timeline-year">${esc(h.year)} — ${esc(h.era)}</div>
          <div style="font-size:0.86rem;color:var(--muted);margin-top:0.2rem;">${esc(h.desc)}</div>
        </div>
      `).join('');

      document.getElementById('legends-list').innerHTML = (state.legends || []).map(l => `
        <div class="news-item">
          <div style="display:flex;justify-content:space-between;"><strong>${esc(l.name)}</strong><span style="color:var(--gold);font-size:0.8rem;font-weight:700;">${esc(l.role)}</span></div>
          <div class="news-desc">${esc(l.stat)}</div>
        </div>
      `).join('');
    }

    function switchTab(name, btn) {
      document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
      btn.classList.add('active');
      ['matchday', 'scale', 'table', 'squad', 'news', 'history', 'account'].forEach(id => {
        document.getElementById('tab-' + id).classList.toggle('hidden', id !== name);
      });
    }

    async function triggerSync(force = false) {
      const btn = document.getElementById('sync-btn');
      btn.disabled = true;
      btn.textContent = 'Syncing...';
      try {
        const res = await fetch('/api/sync.php' + (force ? '?force=1' : ''));
        if (res.ok) {
          state = await res.json();
          renderAll();
        }
      } finally {
        btn.disabled = false;
        btn.textContent = 'Fetch Latest';
      }
    }

    async function submitRegister(e) {
      e.preventDefault();
      const msg = document.getElementById('reg-msg');
      msg.textContent = 'Registering...';
      const res = await fetch('/api/auth.php?action=register', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
        body: JSON.stringify({
          username: document.getElementById('reg-username').value,
          email: document.getElementById('reg-email').value,
          password: document.getElementById('reg-password').value,
          favorite_era: document.getElementById('reg-era').value,
          csrf_token: csrfToken
        })
      });
      const data = await res.json();
      if (data.csrf_token) csrfToken = data.csrf_token;
      if (res.ok) {
        currentUser = data.user;
        msg.textContent = 'Account created and signed in.';
        renderAuth();
      } else {
        msg.textContent = data.error || 'Registration failed.';
      }
    }

    async function submitLogin(e) {
      e.preventDefault();
      const msg = document.getElementById('login-msg');
      msg.textContent = 'Signing in...';
      const res = await fetch('/api/auth.php?action=login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
        body: JSON.stringify({
          identity: document.getElementById('login-identity').value,
          password: document.getElementById('login-password').value,
          csrf_token: csrfToken
        })
      });
      const data = await res.json();
      if (data.csrf_token) csrfToken = data.csrf_token;
      if (res.ok) {
        currentUser = data.user;
        msg.textContent = 'Signed in.';
        renderAuth();
      } else {
        msg.textContent = data.error || 'Sign-in failed.';
      }
    }

    async function logoutUser() {
      const res = await fetch('/api/auth.php?action=logout', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken }
      });
      const data = await res.json();
      if (data.csrf_token) csrfToken = data.csrf_token;
      currentUser = null;
      renderAuth();
    }

    renderAll();
    setInterval(() => triggerSync(false), 60000);
  </script>
</body>
</html>
