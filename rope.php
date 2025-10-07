<?php
// Rope builder with physics simulation and orbit controls.
// Some buttons don't work, its a bit janky, but it works  :P

$DATA_DIR = __DIR__ . '/rope_builds';
if (!is_dir($DATA_DIR)) { @mkdir($DATA_DIR, 0775, true); }

$action = $_GET['action'] ?? null;
if ($action === 'save') {
  $raw = file_get_contents('php://input');
  if (!$raw) { http_response_code(400); echo json_encode(['error' => 'Empty body']); exit; }
  $data = json_decode($raw, true);
  if (!$data) { http_response_code(400); echo json_encode(['error' => 'Invalid JSON']); exit; }
  $id = $data['id'] ?? bin2hex(random_bytes(6));
  $data['id'] = $id;
  $data['saved_at'] = date('c');
  file_put_contents("$DATA_DIR/$id.json", json_encode($data, JSON_PRETTY_PRINT));
  header('Content-Type: application/json');
  echo json_encode(['ok' => true, 'id' => $id]);
  exit;
}
if ($action === 'list') {
  header('Content-Type: application/json');
  $files = glob("$DATA_DIR/*.json");
  $out = [];
  foreach ($files as $f) {
    $j = json_decode(file_get_contents($f), true);
    if ($j) { $out[] = ['id' => $j['id'], 'name' => $j['name'] ?? ('Build ' . $j['id']), 'saved_at' => $j['saved_at'] ?? null]; }
  }
  echo json_encode(['builds' => $out]);
  exit;
}
if ($action === 'get') {
  $id = preg_replace('/[^a-f0-9]/', '', $_GET['id'] ?? '');
  if (!$id || !is_file("$DATA_DIR/$id.json")) { http_response_code(404); echo json_encode(['error' => 'Not found']); exit; }
  header('Content-Type: application/json');
  readfile("$DATA_DIR/$id.json");
  exit;
}

// Only output content if not an API call
if (!isset($_GET['action']) || empty($_GET['action'])) {
?>


<script type="importmap">
{
  "imports": {
    "three": "https://unpkg.com/three@0.160.0/build/three.module.js",
    "three/examples/jsm/": "https://unpkg.com/three@0.160.0/examples/jsm/"
  }
}
</script>

<style>
    :root { --bg:#0e1116; --panel:#161b22; --ink:#c9d1d9; --muted:#8b949e; --accent:#28a745; }
    .rope-builder-container { 
      background: var(--bg); 
      color: var(--ink); 
      font-family: ui-sans-serif, system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial;
      border-radius: 8px;
      overflow: hidden;
      box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
      margin: 16px 0;
    }
    .rope-shell { 
      display: grid; 
      grid-template-columns: 300px 1fr; 
      gap: 16px; 
      padding: 16px; 
      height: 500px; 
      max-height: 80vh;
      box-sizing: border-box; 
    }
    .rope-panel { 
      background: var(--panel); 
      border: 1px solid #222833; 
      border-radius: 14px; 
      padding: 16px; 
      box-shadow: 0 4px 20px rgba(0,0,0,.25); 
      overflow-y: auto;
    }
    .rope-panel h2 { 
      margin: 0 0 8px 0; 
      font-size: 16px; 
    }
    .rope-row { 
      display: grid; 
      grid-template-columns: 1fr auto; 
      align-items: center; 
      gap: 8px; 
      margin: 8px 0; 
    }
    .rope-row label { 
      font-size: 12px; 
      color: var(--muted); 
    }
    .rope-row input[type=range] { 
      width: 100%; 
    }
    .rope-row select, .rope-row input[type=text], .rope-row input[type=number] { 
      width: 100%; 
      background: #0f1420; 
      color: var(--ink); 
      border: 1px solid #2a3240; 
      border-radius: 8px; 
      padding: 6px 8px; 
      font-size: 12px;
    }
    .rope-btn { 
      background: #1f6feb; 
      border: 1px solid #2a7bf0; 
      color: white; 
      border-radius: 8px; 
      padding: 8px 10px; 
      cursor: pointer; 
      font-size: 12px;
    }
    .rope-btn.secondary { 
      background: #30363d; 
      border-color: #424a53; 
    }
    .rope-btn.success { 
      background: var(--accent); 
      border-color: #259c41; 
    }
    .rope-stack { 
      display: flex; 
      gap: 6px; 
      flex-wrap: wrap; 
    }
    .rope-split { 
      display: grid; 
      grid-template-columns: 1fr 1fr; 
      gap: 8px; 
    }
    .rope-canvas-wrap { 
      position: relative; 
      height: 100%; 
    }
    #three-canvas { 
      width: 100%; 
      height: 100%; 
      display: block; 
      border-radius: 8px; 
      overflow: hidden; 
      background: linear-gradient(180deg,#0b0f15,#0a0e14 40%,#06090d); 
    }
    .rope-pill { 
      padding: 2px 6px; 
      border: 1px solid #2a3240; 
      border-radius: 999px; 
      font-size: 10px; 
      color: #a8b3c2; 
    }
    .rope-price { 
      font-size: 18px; 
      font-weight: 700; 
    }
    .rope-note { 
      font-size: 11px; 
      color: var(--muted); 
    }
  </style>

<div class="rope-builder-container">
  <div class="rope-shell" x-data="ropeBuilder" x-init="init()">
    <div class="rope-panel controls">
    <h2>Rope Builder</h2>
    <div class="rope-row"><label>Build name</label><input type="text" x-model="name" placeholder="e.g. 12mm Double-Braid Eye-Eye" /></div>
    <div class="rope-row"><label>Rope type</label>
      <select x-model="type">
        <option value="double_braid">Double Braid</option>
        <option value="kernmantle">Kernmantle</option>
        <option value="three_strand">3‑Strand Laid</option>
      </select>
    </div>
    <div class="rope-split">
      <div class="rope-row"><label>Diameter (mm)</label><input type="number" min="8" max="20" step="1" x-model.number="diameter" /></div>
      <div class="rope-row"><label>Length (m)</label><input type="number" min="1" max="100" step="0.5" x-model.number="length" /></div>
    </div>
    <div class="rope-row"><label>Twist / Lay</label><input type="range" min="0" max="1" step="0.01" x-model.number="twist" /></div>
    <div class="rope-row"><label>Colorway</label>
      <select x-model="colorway">
        <option value="white_blue">White / Blue Fleck</option>
        <option value="orange_black">Orange / Black</option>
        <option value="hi_vis">Hi‑Vis Lime</option>
      </select>
    </div>
    <h2 style="margin-top:14px">Braid Detail</h2>
    <div class="rope-row"><label>Detail</label>
        <select x-model="braidDetail">
            <option value="none">None (fastest)</option>
            <option value="instanced">Instanced strands</option>
        </select>
    </div>
    <template x-if="braidDetail !== 'none'">
        <div>
            <div class="rope-row"><label>Strand count</label><input type="number" min="3" max="24" step="1" x-model.number="strandCount"></div>
            <div class="rope-row"><label>Pitch (m/turn)</label><input type="number" min="0.03" max="0.3" step="0.01" x-model.number="pitch"></div>
            <div class="rope-row"><label>Strand offset</label><input type="range" min="0.15" max="0.6" step="0.01" x-model.number="strandOffset"></div>
        </div>
    </template>


    <h2 style="margin-top:14px">Splices</h2>
    <div class="rope-row"><label><input type="checkbox" x-model="eyeStart"> Eye splice (start)</label><span class="rope-pill" x-text="eyeStart ? spliceLength + ' cm' : '—'"></span></div>
    <div class="rope-row"><label><input type="checkbox" x-model="eyeEnd"> Eye splice (end)</label><span class="rope-pill" x-text="eyeEnd ? spliceLength + ' cm' : '—'"></span></div>
    <div class="rope-row"><label>Splice length (cm)</label><input type="range" min="10" max="50" step="1" x-model.number="spliceLength" /></div>

    <div class="rope-row"><label>Taper realism</label><input type="range" min="0" max="1" step="0.01" x-model.number="taper" /></div>

    <div class="rope-row"><label>Grid / Helpers</label>
      <select x-model="helpers">
        <option value="none">None</option>
        <option value="grid">Grid</option>
        <option value="axes">Axes</option>
      </select>
    </div>
    <h2 style="margin-top:14px">Scale &amp; Context</h2>
    <div class="row"><label><input type="checkbox" x-model="showScale"> 1&nbsp;m scale bar</label><span class="pill">visual only</span></div>
    <div class="row"><label><input type="checkbox" x-model="showCarabiner"> Carabiner reference</label><span class="pill">≈11&nbsp;cm</span></div>

    <h2 style="margin-top:14px">Physics (beta)</h2>
    <div class="row">
      <label><input type="checkbox" x-model="physicsEnabled"> Catenary path</label>
    </div>
    <div class="row">
        <label><input type="checkbox" x-model="noTension"> No-tension (floppy)</label>
        <span class="pill">piecewise V-H-V</span>
      </div>
      <div class="row">
      <span class="pill" x-text="physics && physics.sag_cm != null ? (physics.sag_cm.toFixed(0) + ' cm sag') : '—'"></span>
    </div>
    <div class="split">
    <div class="row"><label>Span (m)</label><input type="number" min="0.5" max="100" step="0.1" x-model.number="span" @input="spanDirty = true" /></div>
      <div class="row"><label>Extra mid load (kg)</label><input type="number" min="0" max="200" step="1" x-model.number="extraLoadKg" /></div>
    </div>
    <div class="split">
      <div class="row"><label>Left height (m)</label><input type="number" min="-5" max="5" step="0.1" x-model.number="anchorLeftH" /></div>
      <div class="row"><label>Right height (m)</label><input type="number" min="-5" max="5" step="0.1" x-model.number="anchorRightH" /></div>
    </div>
    <div class="rope-stack" style="margin-top:10px">
      <button class="rope-btn" @click="resetCamera()">Reset View</button>
      <button class="rope-btn secondary" @click="randomize()">Randomize</button>
      <button class="rope-btn success" @click="saveBuild()">Save Build</button>
      <h2 style="margin-top:14px">Center support</h2>
        <div class="row"><label><input type="checkbox" x-model="showSupport"> Enable center support</label><span class="pill">drag in view</span></div>
        <div class="split">
        <div class="row"><label>Support X (m)</label><input type="number" min="-50" max="50" step="0.1" x-model.number="supportX" /></div>
        <div class="row"><label>Support height (m)</label><input type="number" min="-5" max="5" step="0.05" x-model.number="supportH" /></div>
        </div>
    </div>

    <div style="margin-top:14px">
      <div class="price" x-text="'£' + price.toFixed(2)"></div>
      <div class="note">Auto‑priced by type/diameter/length and splices.</div>
    </div>

    <div style="margin-top:16px">
      <h2 style="display:flex;justify-content:space-between;align-items:center">Saved builds <button class="btn secondary" style="padding:6px 10px;font-size:12px" @click="loadList()">Refresh</button></h2>
      <template x-for="b in builds" :key="b.id">
        <div class="row"><span x-text="b.name + ' (' + (new Date(b.saved_at)).toLocaleString() + ')'" style="font-size:13px"></span>
          <button class="btn" style="padding:6px 10px" @click="loadBuild(b.id)">Load</button>
        </div>
      </template>
    </div>
  </div>

  <div class="rope-panel rope-canvas-wrap">
    <canvas id="three-canvas"></canvas>
  </div>
</div>

<script type="module">
import * as THREE from 'three';
import { OrbitControls } from 'three/examples/jsm/controls/OrbitControls.js';
const R = {
  renderer: null, scene: null, camera: null, controls: null,
  group: null, grid: null, axes: null,
  scaleGroup: null, anchorsGroup: null, supportGroup: null,
  supportHandle: null, raycaster: null, pointer: null,
  draggingSupport: false, lastBBox: null
};

window.ropeBuilder = () => ({
    braidDetail: 'none',
    strandCount: 12,
    pitch: 0.08,               
    strandOffset: 0.35,

    name: '',
    type: 'double_braid',
    diameter: 12, // mm
    length: 5, // m
    twist: 0.35,
    colorway: 'white_blue',
    eyeStart: true,
    eyeEnd: false,
    spliceLength: 30, // cm
    taper: 0.5,
    helpers: 'grid',
    showScale: true,
    showCarabiner: false,
    showSupport: false,
    supportX: 0,     // m from center along X
    supportH: 0.0,

    physicsEnabled: false,
    noTension: false,
    span: 5,            // m
    anchorLeftH: 0,     // m
    anchorRightH: 0,    // m
    extraLoadKg: 0,
    physics: { sag_cm: null, T0_kN: null, needed_m: null, angle_deg: null },
    spanDirty: false,
    price: 0,
    builds: [],
    _texCache: {},
    _normalCache: {},
    _sim: null,         
    _ropeMesh: null,     // THREE.Mesh for the tube
    _ropeRadius: 0,      // cached radius (m)
    floorY: 0,  
    _lastGeomUpdate: 0,
    geomFPS: 30,

  init() {
    // scene setup
    const canvas = document.getElementById('three-canvas');
    R.renderer = new THREE.WebGLRenderer({ canvas, antialias: false, alpha: true, powerPreference: 'high-performance' });
    R.renderer.setPixelRatio(1);
    const w = canvas.clientWidth || canvas.parentElement.clientWidth || 800;
    const h = canvas.clientHeight || canvas.parentElement.clientHeight || 500;
    R.renderer.setSize(w, h, false);

    R.scene  = new THREE.Scene();
    R.camera = new THREE.PerspectiveCamera(45, w / h, 0.01, 100);
    R.camera.position.set(2.6, 1.8, 3.2);

    R.controls = new OrbitControls(R.camera, canvas);
    R.controls.enableDamping = true;

    // lights
    const hemi = new THREE.HemisphereLight(0xffffff, 0x223344, 0.7);
    const dir  = new THREE.DirectionalLight(0xffffff, 0.8);
    dir.position.set(2,3,2);
    R.scene.add(hemi, dir);

    // rope container + helpers
    R.group = new THREE.Group();
    R.scene.add(R.group);

    R.grid = new THREE.GridHelper(10, 10);
    R.axes = new THREE.AxesHelper(1.5);
    R.scene.add(R.grid, R.axes);
    R.scaleGroup = new THREE.Group();
    R.anchorsGroup = new THREE.Group();
    R.supportGroup = new THREE.Group();
    R.scene.add(R.scaleGroup, R.anchorsGroup, R.supportGroup);

    // raycasting for draggable support
    R.raycaster = new THREE.Raycaster();
    R.pointer = new THREE.Vector2();
    canvas.addEventListener('pointerdown', (e)=>this.onPointerDown(e));
    window.addEventListener('pointermove', (e)=>this.onPointerMove(e));
    window.addEventListener('pointerup',   (e)=>this.onPointerUp(e));

    // reactive watchers
    this.$watch('type', () => this.remesh());
    this.$watch('diameter', () => this.remesh());
    this.$watch('length', (val) => { if (!this.spanDirty) this.span = val; this.remesh(); });
    this.$watch('twist', () => this.remesh());
    this.$watch('colorway', () => this.remesh());
    this.$watch('eyeStart', () => this.remesh());
    this.$watch('eyeEnd', () => this.remesh());
    this.$watch('spliceLength', () => this.remesh());
    this.$watch('taper', () => this.remesh());
    this.$watch('braidDetail', () => this.remesh());
    this.$watch('strandCount', () => this.remesh());
    this.$watch('pitch', () => this.remesh());
    this.$watch('strandOffset', () => this.remesh());
    this.$watch('helpers', () => this.updateHelpers());
    this.$watch('showScale', () => this.updateScaleContext());
    this.$watch('showCarabiner', () => this.updateScaleContext());
    this.$watch('noTension', () => {
      // Always use remesh() for noTension changes to ensure clean rebuild
      this.remesh();
    });
    this.$watch('physicsEnabled', (v) => {
      if (v && !this.spanDirty) this.span = this.length;
      this.updateSupportViz();
      this.initRopeSim(true); // instead of remesh()
    });
    this.$watch('span',           () => this.initRopeSim(true));
    this.$watch('anchorLeftH',    () => this.initRopeSim(true));
    this.$watch('anchorRightH',   () => this.initRopeSim(true));
    // keep extraLoadKg behavior (UI-only metric); no geometry rebuild needed
    this.$watch('extraLoadKg',    () => {/* no geometry work */});

    this.$watch('showSupport', () => { this.updateSupportViz(); this.initRopeSim(true); });
    // while dragging support, avoid heavy rebuilds
    // i think this bit is broken  
    this.$watch('supportX',   () => { this.updateSupportViz(); this.initRopeSim(true); if (this.noTension) this.updateRopeMeshFromSim(); });
    this.$watch('supportH',   () => { this.updateSupportViz(); this.initRopeSim(true); if (this.noTension) this.updateRopeMeshFromSim(); });
    // initial
    this.span = this.length;                 // span follows length initially
    this.initRopeSim(true);                  // build particles + mesh (always-on)
    this.remesh();                           // material/visuals
    this.updatePrice();
    this.updateScaleContext();
    this.updateSupportViz();
    this._lastT = performance.now();
    this.animate();
    window.addEventListener('resize', () => this.resize());
    this.loadList();
  },

  animate() {
    requestAnimationFrame(() => this.animate());

    // step rope sim (always-on)
    if (this._sim) {
      const now = performance.now();
      const dt  = Math.min(0.033, ((this._lastT ?? now) ? (now - (this._lastT ?? now)) / 1000 : 1/60));
      this._lastT = now;
      this.stepRopeSim(dt);

      // Throttle TubeGeometry regeneration
      const minInterval = this.noTension ? 1000 / 10 : 1000 / (this.geomFPS || 30); // 10fps for static, 30fps for physics
      if (now - (this._lastGeomUpdate || 0) >= minInterval) {
        this.updateRopeMeshFromSim();
        this._lastGeomUpdate = now;
      }
    }

    R.controls.update();
    R.renderer.render(R.scene, R.camera);
  },

  resize() {
    const canvas = R.renderer.domElement;
    const w = canvas.clientWidth || canvas.parentElement.clientWidth || 800;
    const h = canvas.clientHeight || canvas.parentElement.clientHeight || 600;
    R.renderer.setSize(w, h, false);
    R.camera.aspect = w / h;
    R.camera.updateProjectionMatrix();
  },

  updateHelpers() {
    R.grid.visible = this.helpers === 'grid';
    R.axes.visible = this.helpers === 'axes';
  },

  resetCamera() {
    R.camera.position.set(2.6, 1.8, 3.2);
    R.controls.target.set(0,0,0);
  },

  randomize() {
    const types = ['double_braid','kernmantle','three_strand'];
    const colors = ['white_blue','orange_black','hi_vis'];
    this.type = types[Math.floor(Math.random()*types.length)];
    this.colorway = colors[Math.floor(Math.random()*colors.length)];
    this.diameter = 8 + Math.floor(Math.random()*9); // 8..16mm
    this.length = +(1 + Math.random()*30).toFixed(1);
    this.eyeStart = Math.random()>0.5; this.eyeEnd = Math.random()>0.5;
    this.spliceLength = 20 + Math.floor(Math.random()*21);
    this.taper = Math.random();
    this.twist = Math.random();
  },

  // geometry & material
  remesh() {
    if (!R.group) return;
    if (this.physicsEnabled && this._ropeMesh && !this.noTension) {
      const tex = this.makeRopeTexture(this.type, this.colorway, this.twist);
      const normal = this.makeNormalMap(this.type);
      this._ropeMesh.material.map = tex;
      this._ropeMesh.material.normalMap = normal;
      this._ropeMesh.material.needsUpdate = true;

      this.updateAnchors();
      this.updateScaleContext();
      this.updatePrice();
      return; 
    }

    // Non-physics path, rebuild static geometry
    // clears old 
    while (R.group.children.length) R.group.remove(R.group.children[0]);

    // slight bow so u can see depth
    const isPhys = this.physicsEnabled;
    const span = Math.max(0.5, isPhys ? this.span : this.length);
    const segments = 120;
    const r = (this.diameter / 1000) / 2;

    let path;
    let leftAnchor = new THREE.Vector3(-span/2, isPhys ? this.anchorLeftH : 0, 0);
    let rightAnchor = new THREE.Vector3(span/2, isPhys ? this.anchorRightH : 0, 0);

    if (isPhys) {
      let pts;
      if (this.showSupport) {
        // Contact point at the roller top (updateSupportViz positions the roller so its top is at supportH)
        const xs = Math.max(-span/2, Math.min(span/2, this.supportX));
        const contactY = this.supportH;

        const yL = this.anchorLeftH;
        const yR = this.anchorRightH;

        // Minimum rope needed just to cover vertical drops
        const minLeft  = Math.abs(contactY - yL);
        const minRight = Math.abs(yR - contactY);

        // If total rope is too short to cover both verticals, clamp (prevents NaNs)
        const minTotal = minLeft + minRight;
        const totalL   = Math.max(this.length, minTotal);

        // Share remaining slack between sides (equal split looks/feels right)
        const slack  = totalL - minTotal;
        const Lleft  = minLeft  + slack * 0.5;
        const Lright = minRight + slack * 0.5;

        // Max horizontal reach each side can have without stretching
        const dyL = contactY - yL;
        const dyR = yR - contactY;
        const SleftMax  = Math.sqrt(Math.max(0, Lleft  * Lleft  - dyL * dyL));
        const SrightMax = Math.sqrt(Math.max(0, Lright * Lright - dyR * dyR));

        // Endpoints that respect fixed length
        const x0 = xs - SleftMax;
        const x2 = xs + SrightMax;

        const segL = Math.max(16, Math.floor(segments / 2));

        // Build left & right segments; if S≈0, use a pure vertical dangle
        let leftPts, rightPts;
        if (this.noTension) {
          leftPts  = this.floppyBetween(x0, yL, xs, contactY, Lleft,  segL);
          rightPts = this.floppyBetween(xs, contactY, x2, yR, Lright, segL);
        } else {
          leftPts  = (SleftMax  > 1e-5)
            ? this.catenaryBetween(x0, yL, xs, contactY, Lleft,  segL)
            : this.verticalSegment(xs, contactY, Lleft,  segL);
          rightPts = (SrightMax > 1e-5)
            ? this.catenaryBetween(xs, contactY, x2, yR, Lright, segL)
            : this.verticalSegment(xs, contactY, Lright, segL);
        }
        // Combine (avoid duplicating the contact point)
        pts = leftPts.concat(rightPts.slice(1));
      } else {
        // Single-span catenary with fixed total length
        pts = this.noTension
        ? this.floppyBetween(-span/2, this.anchorLeftH, span/2, this.anchorRightH, this.length, segments)
        : this.catenaryBetween(-span/2, this.anchorLeftH, span/2, this.anchorRightH, this.length, segments);
      }

      // defensive fallback to bow if bad
      const valid =
        Array.isArray(pts) && pts.length >= 8 &&
        pts.every(p => p && isFinite(p.x) && isFinite(p.y) && isFinite(p.z));

      if (!valid) {
        const bow = [];
        for (let i=0;i<=segments;i++) {
          const t = i/segments, x=(t-0.5)*span, y=Math.sin(t*Math.PI)*0.1;
          bow.push(new THREE.Vector3(x,y,0));
        }
        pts = bow;
      }

      path = new THREE.CatmullRomCurve3(pts);
      this._lastAnchors = { left: leftAnchor, right: rightAnchor, span };
    } else {
      const pts = [];
      for (let i=0;i<=segments;i++) {
        const t = i/segments;
        const x = (t-0.5)*span;
        const y = Math.sin(t*Math.PI)*0.1; // slight arc
        const z = 0;
        pts.push(new THREE.Vector3(x,y,z));
      }
      path = new THREE.CatmullRomCurve3(pts);
      this._lastAnchors = { left: leftAnchor, right: rightAnchor, span };
    }
    const m = Math.max(0.5, this.length);

    // Make a tubular rope, then apply thread-like normal detail
    const tubularSegments = Math.min(220, Math.max(60, Math.floor(this.length * 40))); // was *120
    const radialSegments = 12; // was 24
    const geometry = new THREE.TubeGeometry(path, tubularSegments, r, radialSegments, false);

    // Procedural texture for colorway / braid illusion
    const tex = this.makeRopeTexture(this.type, this.colorway, this.twist);
    tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
    tex.repeat.set(this.length*3, 1);

    const normal = this.makeNormalMap(this.type);
    normal.wrapS = normal.wrapT = THREE.RepeatWrapping;
    normal.repeat.set(this.length*10, 1);

    const mat = new THREE.MeshStandardMaterial({
      map: tex, normalMap: normal, metalness: 0, roughness: 0.7,
    });

    const rope = new THREE.Mesh(geometry, mat);

    // Taper ends for splice realism
    if (this.taper > 0) {
      const a = geometry.attributes.position;
      const v = new THREE.Vector3();
      for (let i=0;i<a.count;i++) {
        v.fromBufferAttribute(a, i);
        const t = (v.x + m/2) / m; // 0..1 along length
        const taperZone = this.spliceLength/100 / m; // splice length in m, fraction of rope
        let scale = 1.0;
        if (this.eyeStart && t < taperZone) {
          const k = 1 - (t / taperZone);
          scale = 1 - this.taper * 0.35 * k; // shrink radius near start
        }
        if (this.eyeEnd && t > 1 - taperZone) {
          const k = 1 - ((1-t) / taperZone);
          scale = 1 - this.taper * 0.35 * k;
        }
        v.sub(new THREE.Vector3(v.x, 0, 0));
        v.multiplyScalar(scale).add(new THREE.Vector3((t-0.5)*m, 0, 0));
        a.setXYZ(i, v.x, v.y, v.z);
      }
      a.needsUpdate = true; geometry.computeVertexNormals();
    }

    R.group.add(rope);
    geometry.computeBoundingBox();
    R.lastBBox = geometry.boundingBox ? geometry.boundingBox.clone() : null;
    this.updateAnchors();
    this.updateScaleContext();

    // Eye splice visual markers (simple sleeves)
    const sleeves = [];
    const sleeveMat = new THREE.MeshStandardMaterial({ color: 0x333a44, metalness:0.2, roughness:0.5 });
    const sleeveLen = (this.spliceLength/100);
    const sleeveGeom = new THREE.CylinderGeometry(r*1.15, r*1.15, sleeveLen, 24, 1, true);

    if (this.eyeStart) {
      const s = new THREE.Mesh(sleeveGeom, sleeveMat);
      s.rotation.z = Math.PI/2; s.position.x = -m/2 + sleeveLen/2; sleeves.push(s);
    }
    if (this.eyeEnd) {
      const s = new THREE.Mesh(sleeveGeom, sleeveMat);
      s.rotation.z = Math.PI/2; s.position.x = m/2 - sleeveLen/2; sleeves.push(s);
    }
    sleeves.forEach(s => R.group.add(s));

    // --- Optional instanced strand ridges for braided look ---
    if (this.braidDetail !== 'none') {
      // Frames along the rope so we can offset around the core
      const frames = path.computeFrenetFrames(tubularSegments, false);

      // How many instances per strand along the length (lower cap)
      const samples = Math.min(180, Math.max(80, Math.floor(this.length * 60)));

      // Approx total turns over the rope, based on pitch (meters per full turn)
      const approxLen = path.getLength();
      const turns = approxLen / this.pitch;

      // Small capsule segment that we’ll instance along each strand path
      const capGeom = new THREE.CapsuleGeometry(r * this.strandOffset * 0.25, r * this.strandOffset * 0.6, 4, 6);
      const capMat  = new THREE.MeshStandardMaterial({ color: 0xdddddd, roughness: 0.6 });

      for (let sIdx = 0; sIdx < this.strandCount; sIdx++) {
        const inst = new THREE.InstancedMesh(capGeom, capMat, samples);
        const phi0 = (2 * Math.PI * sIdx) / this.strandCount;

        const m4 = new THREE.Matrix4();
        const quat = new THREE.Quaternion();
        const up = new THREE.Vector3(0, 1, 0);
        const n = new THREE.Vector3();
        const b = new THREE.Vector3();

        for (let i = 0; i < samples; i++) {
          const u = i / (samples - 1);
          const idx = Math.min(frames.tangents.length - 1, Math.floor(u * (frames.tangents.length - 1)));

          const center = path.getPointAt(u);
          n.copy(frames.normals[idx]);
          b.copy(frames.binormals[idx]);

          // Helical angle at this u
          const theta = (2 * Math.PI * turns * u) + phi0;

          // Offset around the core (scaled by core radius and strandOffset factor)
          const offset = n.clone().multiplyScalar(Math.cos(theta) * r * this.strandOffset)
                        .add(b.clone().multiplyScalar(Math.sin(theta) * r * this.strandOffset));

          const pos = center.clone().add(offset);

          // Orient the capsule so its local up (0,1,0) points along the tangent
          const tvec = frames.tangents[idx];
          quat.setFromUnitVectors(up, tvec);

          m4.compose(pos, quat, new THREE.Vector3(1, 1, 1));
          inst.setMatrixAt(i, m4);
        }

        inst.instanceMatrix.needsUpdate = true;
        R.group.add(inst);
      }
    }

    this.updatePrice();
  },


  makeRopeTexture(type, colorway, twist) {
    const key = `${type}|${colorway}|${Math.round((twist || 0) * 50)}`;
    if (this._texCache[key]) return this._texCache[key];

    const c = document.createElement('canvas');
    c.width = 256; c.height = 16; // smaller than 512x32
    const ctx = c.getContext('2d');

    const palettes = {
      white_blue: ['#e8ecf2', '#0a57ff', '#a7b9ff'],
      orange_black: ['#ff7a00', '#111318', '#ffb36b'],
      hi_vis: ['#c5ff2b', '#1b1f27', '#e9ff8a']
    };
    const p = palettes[colorway] || palettes.white_blue;

    // background core
    ctx.fillStyle = p[0]; ctx.fillRect(0,0,c.width,c.height);

    // diagonal flecks to simulate sheath pattern
    const spacing = 24;
    ctx.strokeStyle = p[1]; ctx.lineWidth = 5;
    for (let x=-96; x<c.width+96; x+=spacing) {
      ctx.beginPath();
      ctx.moveTo(x, 0);
      ctx.lineTo(x+96*(0.6+(twist||0)*0.8), c.height);
      ctx.stroke();
    }
    ctx.globalAlpha = 0.6; ctx.strokeStyle = p[2]; ctx.lineWidth = 3;
    for (let x=-80; x<c.width+80; x+=spacing) {
      ctx.beginPath();
      ctx.moveTo(x, 0);
      ctx.lineTo(x+96*(0.4+(twist||0)*0.9), c.height);
      ctx.stroke();
    }
    ctx.globalAlpha = 1;

    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
    tex.flipY = false; 
    tex.premultiplyAlpha = false;
    return (this._texCache[key] = tex);
  },


  makeNormalMap(type) {
    if (this._normalCache[type]) return this._normalCache[type];
    const c = document.createElement('canvas');
    c.width = 128; c.height = 128; // to be smaller than 256x256
    const ctx = c.getContext('2d');
    const ridges = type === 'three_strand' ? 6 : 12;
    for (let i=0;i<ridges;i++) {
      const y = (i+0.5)*c.height/ridges;
      const grad = ctx.createLinearGradient(0,y-2,0,y+2);
      grad.addColorStop(0,'#7f7fff');
      grad.addColorStop(0.5,'#8080ff');
      grad.addColorStop(1,'#7f7fff');
      ctx.fillStyle = grad;
      ctx.fillRect(0,y-2,c.width,4);
    }
    const tex = new THREE.CanvasTexture(c);
    tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
    tex.flipY = false;
    tex.premultiplyAlpha = false;
    return (this._normalCache[type] = tex);
  },
      // --- LIVE SCALE & CONTEXT ---
  updateAnchors() {
    // clear anchors group
    while (R.anchorsGroup.children.length) {
      const o = R.anchorsGroup.children.pop();
      if (o.geometry) o.geometry.dispose();
      if (o.material) { if (o.material.map) o.material.map.dispose(); o.material.dispose(); }
    }
    if (!this.physicsEnabled || !this._lastAnchors) return;
    const geo = new THREE.SphereGeometry(0.03, 16, 16);
    const mat = new THREE.MeshStandardMaterial({ color: 0x88aaff, metalness: 0.1, roughness: 0.8 });
    const L = new THREE.Mesh(geo, mat); L.position.copy(this._lastAnchors.left);
    const Rm = new THREE.Mesh(geo, mat); Rm.position.copy(this._lastAnchors.right);
    R.anchorsGroup.add(L, Rm);
  },

  makeScaleTexture() {
    const c = document.createElement('canvas');
    c.width = 1000; c.height = 120;
    const ctx = c.getContext('2d');
    ctx.clearRect(0,0,c.width,c.height);
    ctx.strokeStyle = '#c9d1d9';
    ctx.fillStyle = '#c9d1d9';
    ctx.lineWidth = 2;

    // ticks 0..100 cm
    for (let cm = 0; cm <= 100; cm++) {
      const x = Math.round((cm/100) * c.width);
      const h = (cm % 10 === 0) ? 50 : (cm % 5 === 0 ? 35 : 20);
      ctx.beginPath(); ctx.moveTo(x, 0); ctx.lineTo(x, h); ctx.stroke();
      if (cm % 10 === 0) { ctx.font = '20px system-ui'; ctx.fillText(String(cm), x + 4, 70); }
    }
    ctx.font = '28px system-ui';
    ctx.fillText('1 m', c.width - 110, 110);

    const tex = new THREE.CanvasTexture(c);
    tex.minFilter = THREE.LinearFilter;
    tex.wrapS = tex.wrapT = THREE.ClampToEdgeWrapping;
    tex.flipY = false;  
    tex.premultiplyAlpha = false;
    return tex;
  },

  buildCarabinerRef() {
    const g = new THREE.Group();
    const ringGeo = new THREE.TorusGeometry(0.045, 0.005, 12, 28);
    const mat = new THREE.MeshStandardMaterial({ color: 0xc0c8d0, metalness: 0.55, roughness: 0.35 });
    const ring = new THREE.Mesh(ringGeo, mat);
    ring.rotation.x = Math.PI/2;
    g.add(ring);
    const gate = new THREE.Mesh(new THREE.BoxGeometry(0.06, 0.005, 0.01), mat);
    gate.position.set(0.03, 0, 0.0);
    g.add(gate);
    // approx overall ~0.11 m tall
    return g;
  },

  updateScaleContext() {
    // clear scale group
    while (R.scaleGroup.children.length) {
      const o = R.scaleGroup.children.pop();
      if (o.geometry) o.geometry.dispose();
      if (o.material) { if (o.material.map) o.material.map.dispose(); o.material.dispose(); }
    }
    if (!this.showScale && !this.showCarabiner) return;

    const bb = R.lastBBox;
    const xCenter = bb ? (bb.min.x + bb.max.x) / 2 : 0;
    const yBelow = bb ? (bb.min.y - 0.18) : -0.18;
    const zFront = 0;

    if (this.showScale) {
      const tex = this.makeScaleTexture();
      const plane = new THREE.Mesh(
        new THREE.PlaneGeometry(1.0, 0.06),
        new THREE.MeshBasicMaterial({ map: tex, transparent: true })
      );
      plane.position.set(xCenter, yBelow, zFront);
      R.scaleGroup.add(plane);
    }

    if (this.showCarabiner) {
      const carb = this.buildCarabinerRef();
      carb.position.set(xCenter - 0.65, yBelow + 0.03, zFront);
      R.scaleGroup.add(carb);
    }
  },
  updateSupportViz() {
    // clear previous
    while (R.supportGroup.children.length) {
      const o = R.supportGroup.children.pop();
      if (o.geometry) o.geometry.dispose();
      if (o.material) { if (o.material.map) o.material.map.dispose(); o.material.dispose(); }
    }
    if (!this.showSupport) { R.supportHandle = null; return; }

    const span = Math.max(0.5, this.span);
    const xs = Math.max(-span/2, Math.min(span/2, this.supportX));
    const ys = this.supportH;

    // simple post
    const postH = Math.max(0.05, ys - (this.anchorLeftH + this.anchorRightH)/2 + 0.05);
    const cyl = new THREE.Mesh(
      new THREE.CylinderGeometry(0.02, 0.02, Math.abs(postH), 16),
      new THREE.MeshStandardMaterial({ color: 0x485060, roughness: 0.8 })
    );
    cyl.position.set(xs, ys - Math.abs(postH)/2, 0);
    R.supportGroup.add(cyl);

    // top roller (visual)
    const rollerR = 0.04;
    const roller = new THREE.Mesh(
      new THREE.CapsuleGeometry(rollerR, 0.06, 6, 12),
      new THREE.MeshStandardMaterial({ color: 0x7b8899, metalness: 0.2, roughness: 0.5 })
    );
    roller.rotation.z = Math.PI/2;
    roller.position.set(xs, ys - rollerR, 0); // top at ys
    R.supportGroup.add(roller);

    // draggable handle (small sphere)
    const handle = new THREE.Mesh(
      new THREE.SphereGeometry(0.03, 16, 16),
      new THREE.MeshStandardMaterial({ color: 0x9fb3ff, roughness: 0.8, transparent: true, opacity: 0.85 })
    );
    handle.position.set(xs, ys, 0);
    handle.userData.isSupportHandle = true;
    R.supportGroup.add(handle);
    R.supportHandle = handle;
  },

  // --- Dragging: raycast to XY plane (z=0) ---
  screenToRay(e) {
    const rect = R.renderer.domElement.getBoundingClientRect();
    R.pointer.x = ((e.clientX - rect.left) / rect.width) * 2 - 1;
    R.pointer.y = -((e.clientY - rect.top) / rect.height) * 2 + 1;
    R.raycaster.setFromCamera(R.pointer, R.camera);
  },

  intersectPlaneZ0() {
    const planeZ = new THREE.Plane(new THREE.Vector3(0,0,1), 0); // z=0
    const pt = new THREE.Vector3();
    R.raycaster.ray.intersectPlane(planeZ, pt);
    return pt;
  },

  onPointerDown(e) {
    if (!this.physicsEnabled || !this.showSupport) return;
    this.screenToRay(e);
    if (!R.supportHandle) return;
    const hits = R.raycaster.intersectObject(R.supportHandle, true);
    if (hits.length) {
      R.draggingSupport = true;
      R.controls.enabled = false;
    }
  },

  onPointerMove(e) {
    if (!R.draggingSupport) return;
    this.screenToRay(e);
    const p = this.intersectPlaneZ0();
    const span = Math.max(0.5, this.span);
    // constrain to span & reasonable height range
    this.supportX = Math.max(-span/2, Math.min(span/2, p.x));
    this.supportH = Math.max(-5, Math.min(5, p.y));
  },

  onPointerUp() {
    if (R.draggingSupport) {
      R.draggingSupport = false;
      R.controls.enabled = true;
    }
  },

  // --- Split rope length between left/right spans robustly ---
  splitLengths(Ltotal, Sleft, Sright) {
    const eps = 1.001; // must exceed span slightly
    const minLleft  = Sleft  * eps;
    const minLright = Sright * eps;

    // proportional split by span
    let Lleft  = Math.max(minLleft,  (Sleft / (Sleft + Sright)) * Ltotal);
    let Lright = Ltotal - Lleft;

    // ensure right meets its minimum; if not, borrow from left
    if (Lright < minLright) {
      Lright = minLright;
      Lleft  = Math.max(minLleft, Ltotal - Lright);
    }
    // final guard
    if (Lleft + Lright > Ltotal) {
      const scale = Ltotal / (Lleft + Lright);
      Lleft *= scale; Lright *= scale;
    }
    return { Lleft, Lright };
  },

  // Build catenary between two arbitrary XY points using given length
  catenaryBetween(x0, y0, x1, y1, L, segs = 120) {
    const S  = Math.max(1e-6, Math.abs(x1 - x0));   // horizontal span
    const dy = y1 - y0;                              // vertical difference
    const Lmin = Math.hypot(S, dy) * 1.0001;         // must exceed straight-line
    const Luse = Math.max(L, Lmin);

    // Solve 2a*sinh(S/(2a)) = sqrt(L^2 - dy^2)  for a (monotone => bisection)
    const D = Math.max(1e-9, Math.sqrt(Math.max(Luse*Luse - dy*dy, 1e-9)));
    const g = (a) => 2*a*Math.sinh(S/(2*a)) - D;

    let low = 1e-6, high = Math.max(1.0, S*10), guard = 0;
    while (g(high) > 0 && guard++ < 60) high *= 2;   // ensure g(high) < 0
    for (let i=0;i<80;i++) {                          // bisection
      const mid = 0.5*(low+high);
      if (g(mid) > 0) low = mid; else high = mid;
    }
    const a = 0.5*(low+high);

    // Horizontal shift so the curve hits both heights:
    // u = (S/(2a)) - atanh(dy/L)
    const tanhArg = Math.max(-0.999999, Math.min(0.999999, dy / Luse));
    const u  = (S/(2*a)) - 0.5*Math.log((1+tanhArg)/(1-tanhArg)); // atanh
    const xc = a * u;                                             // shift
    const C  = y0 - a * Math.cosh((0 - xc)/a);                    // vertical offset (x=0 at left point)

    // Sample world-space points from x0..x1
    const dir = (x1 >= x0) ? 1 : -1;
    const pts = [];
    for (let i=0;i<=Math.max(8, segs); i++) {
      const t  = i/Math.max(8, segs);
      const xL = S * t;                         // local x from left endpoint
      const y  = a * Math.cosh((xL - xc)/a) + C;
      pts.push(new THREE.Vector3(x0 + dir*xL, y, 0));
    }
    return pts;
  },

    // --- PHYSICS-LITE: catenary, sag & tension estimates ---
    estimateMassPerM() {
        const d = this.diameter / 1000; // m
        const area = Math.PI * (d/2) * (d/2);
        const typeFactor = (this.type === 'kernmantle') ? 0.92 : (this.type === 'three_strand' ? 1.05 : 1.0);
        const rhoEff = 700 * typeFactor; // kg/m^3, effective (accounts for voids)
        return rhoEff * area; // kg/m
    },

    solveCatenaryA(S, L) {
        // Solve 2a*sinh(S/2a) = L with a robust high-bracket
        const f = (a) => 2*a*Math.sinh(S/(2*a)) - L;
        let low = 1e-9, high = 1.0, guard = 0;
        while (f(high) > 0 && guard++ < 60) high *= 2; // expand until f(high) < 0
        for (let i = 0; i < 80; i++) {
        const a = 0.5 * (low + high);
        if (f(a) > 0) low = a; else high = a;
        }
        return 0.5 * (low + high);
    },

    makeCatenaryPoints(span, L, hL, hR, segments, extraKg) {
        // sanitize inputs
        const S = Math.max(0.5, Number(span) || 0.5);
        const segs = Math.max(8, Math.floor(segments || 120)); // need >= 4 for CatmullRom, we use 8+
        const Lmin = S * 1.001;
        const Luse = Math.max(Number(L) || Lmin, Lmin);

        // Solve for 'a' in 2a*sinh(S/2a) = L
        const f = (a) => 2*a*Math.sinh(S/(2*a)) - Luse;

        // bracket and bisect robustly; clamp 'a' to sensible range
        let low = 1e-6, high = Math.max(1.0, S), guard = 0;
        while (f(high) > 0 && guard++ < 60) high *= 2;
        for (let i = 0; i < 80; i++) {
          const mid = 0.5 * (low + high);
          if (f(mid) > 0) low = mid; else high = mid;
        }
        let a = 0.5 * (low + high);
        if (!isFinite(a) || a <= 0) a = S; // final clamp

        const coshC = Math.cosh(S/(2*a));
        let sag = a * (coshC - 1);
        if (!isFinite(sag)) sag = 0;

        // distributed weight per length (rope + optional extra approximated as uniform)
        const mpm = Math.max(0, this.estimateMassPerM() || 0); // kg/m
        const g = 9.81;
        const w = mpm * g + ((extraKg || 0) > 0 ? (extraKg * g) / Luse : 0); // N/m
        const T0 = w * a; // N
        const angle = Math.atan(Math.sinh(S/(2*a))) * 180/Math.PI;

        this.physics = {
          sag_cm: sag * 100,
          T0_kN: isFinite(T0) ? T0 / 1000 : null,
          needed_m: Luse,
          angle_deg: isFinite(angle) ? angle : null
        };

        // build points, blending catenary with endpoint height difference
        const pts = [];
        for (let i = 0; i <= segs; i++) {
          const t = i / segs;
          const x = (t - 0.5) * S;

          // catenary with ends at y=0 baseline
          let y_c = - (a * Math.cosh(x / a) - a * coshC);
          if (!isFinite(y_c)) y_c = 0;

          // linear height difference from anchors
          const y_lin = (Number(hL) || 0) + ((x + S/2) / S) * ((Number(hR) || 0) - (Number(hL) || 0));

          pts.push(new THREE.Vector3(x, y_c + y_lin, 0));
        }
        return pts;
    },

    verticalSegment(xTop, yTop, L, segs = 60) {
      const n = Math.max(8, segs);
      const pts = [];
      for (let i = 0; i <= n; i++) {
        const t = i / n;
        // Y-up world: dangling goes downward from the support
        pts.push(new THREE.Vector3(xTop, yTop - L * t, 0));
      }
      return pts;
    },
    floppyBetween(x0, y0, x1, y1, L, segs = 120) {
    // Piecewise: vertical down from (x0,y0) to y*, horizontal to (x1,y*), vertical up to (x1,y1)
    const S = Math.abs(x1 - x0);
    const taxiMin = S + Math.abs(y1 - y0) + 1e-6;

    // If not enough length for pure V-H-V, fall back to catenary/straight
    if (L <= taxiMin) return this.catenaryBetween(x0, y0, x1, y1, Math.max(L, taxiMin), segs);

    // Lowest point y* that uses exactly L
    const yStar = (y0 + y1 + S - L) / 2;

    const n = Math.max(12, segs);
    const pts = [];

    // left vertical
    const nV1 = Math.max(4, Math.floor(n * ((y0 - yStar) / L)));
    for (let i = 0; i <= nV1; i++) {
      const t = i / nV1;
      pts.push(new THREE.Vector3(x0, y0 + (yStar - y0) * t, 0));
    }

    // horizontal
    const nH = Math.max(4, Math.floor(n * (S / L)));
    for (let i = 1; i <= nH; i++) {
      const t = i / nH;
      const x = x0 + Math.sign(x1 - x0) * S * t;
      pts.push(new THREE.Vector3(x, yStar, 0));
    }

    // right vertical
    const nV2 = Math.max(4, Math.floor(n * ((y1 - yStar) / L)));
    for (let i = 1; i <= nV2; i++) {
      const t = i / nV2;
      pts.push(new THREE.Vector3(x1, yStar + (y1 - yStar) * t, 0));
    }
    return pts;
  },

    // --- Anchors helper used by the sim (left/right + optional support) ---
  getSimAnchors() {
    const S = Math.max(0.5, this.span);
    const left  = new THREE.Vector3(-S/2, this.anchorLeftH, 0);
    const right = new THREE.Vector3( S/2, this.anchorRightH, 0);
    const hasSupport = !!this.showSupport;
    const xs = Math.max(-S/2, Math.min(S/2, this.supportX));
    const support = hasSupport ? new THREE.Vector3(xs, this.supportH, 0) : null;
    return { S, left, right, support };
  },

  // --- Build / rebuild the particle rope (always-on) ---
  initRopeSim(force = false) {
    const { S, left, right, support } = this.getSimAnchors();
    const N = Math.max(20, Math.floor(this.length * 18));  // was *40
    const rest = this.length / (N - 1);                    // inextensible link

    const sig = [
      N, rest.toFixed(4), S.toFixed(3),
      left.y.toFixed(3), right.y.toFixed(3),
      support ? (support.x.toFixed(3) + ':' + support.y.toFixed(3)) : 'nosup'
    ].join('|');

    if (!force && this._sim && this._sim.sig === sig) return;

    // positions distributed horizontally between anchors (start relaxed)
    const pos = [], prev = [], pin = new Array(N).fill(false);
    for (let i = 0; i < N; i++) {
      const t = i / (N - 1);
      const x = THREE.MathUtils.lerp(left.x, right.x, t);
      const y = THREE.MathUtils.lerp(left.y, right.y, t);
      const p = new THREE.Vector3(x, Math.max(this.floorY, y), 0);
      pos.push(p);
      prev.push(p.clone()); // zero velocity
    }

    // pin ends to anchors
    pin[0]     = true;
    pin[N - 1] = true;

    // if support is shown, pin the nearest particle to roller top (lets rope drape both sides)
    let iSup = -1;
    if (support) {
      const u = (support.x - left.x) / (right.x - left.x);
      iSup = Math.max(0, Math.min(N - 1, Math.round(u * (N - 1))));
      pin[iSup] = true;
      pos[iSup].copy(support);
      prev[iSup].copy(support);
    }

    this._sim = { pos, prev, pin, rest, n: N, sig, iSup };

    // create mesh if missing
    if (!this._ropeMesh) {
      const r = (this.diameter / 1000) / 2;
      this._ropeRadius = r;

      const tex = this.makeRopeTexture(this.type, this.colorway, this.twist);
      tex.wrapS = tex.wrapT = THREE.RepeatWrapping;
      tex.repeat.set(this.length * 3, 1);

      const normal = this.makeNormalMap(this.type);
      normal.wrapS = normal.wrapT = THREE.RepeatWrapping;
      normal.repeat.set(this.length * 10, 1);

      const mat = new THREE.MeshStandardMaterial({
        map: tex, normalMap: normal, metalness: 0, roughness: 0.7
      });

      // start with a tiny geometry; we replace it right away
      this._ropeMesh = new THREE.Mesh(new THREE.CylinderGeometry(r, r, 0.01, 8), mat);
      while (R.group.children.length) R.group.remove(R.group.children[0]);
      R.group.add(this._ropeMesh);
    }
    // refresh geometry from current particles
    this.updateRopeMeshFromSim();
  },

  // --- PBD step with gravity + hard floor + inextensible links ---
  stepRopeSim(dt) {
    const s = this._sim; if (!s) return;
    
    // Skip physics simulation entirely when noTension is enabled
    if (this.noTension) return;
    
    const substeps = 2;  // increased for better stability
    const iters    = 10;  // increased for stronger constraints
    const g = -9.81;

    // re-pin anchors/support to their latest positions (UI may move them)
    const { left, right, support } = this.getSimAnchors();
    s.pos[0].copy(left);    s.prev[0].copy(left);
    s.pos[s.n - 1].copy(right); s.prev[s.n - 1].copy(right);
    if (support && s.iSup >= 0) {
      s.pos[s.iSup].copy(support); s.prev[s.iSup].copy(support);
    }

    for (let ss = 0; ss < substeps; ss++) {
      const h = dt / substeps;

      // re-enforce pinned positions at start of substep
      s.pos[0].copy(left);    s.prev[0].copy(left);
      s.pos[s.n - 1].copy(right); s.prev[s.n - 1].copy(right);
      if (support && s.iSup >= 0) {
        s.pos[s.iSup].copy(support); s.prev[s.iSup].copy(support);
      }

      // integrate (verlet)
      for (let i = 0; i < s.n; i++) {
        if (s.pin[i]) continue;
        const p = s.pos[i], prev = s.prev[i];

        const vx = p.x - prev.x;
        const vy = p.y - prev.y;

        s.prev[i].set(p.x, p.y, 0);
        p.x += vx;
        p.y += vy + g * h * h;

        // hard floor @ Y=floorY
        if (p.y < this.floorY) {
          p.y = this.floorY;
          // crude friction
          const vx2 = p.x - s.prev[i].x;
          p.x = s.prev[i].x + vx2 * 0.6;
        }
      }

      // satisfy distance constraints (skip if noTension is enabled)
      if (!this.noTension) {
        for (let k = 0; k < iters; k++) {
          for (let i = 0; i < s.n - 1; i++) {
            const a = s.pos[i], b = s.pos[i + 1];
            let dx = b.x - a.x;
            let dy = b.y - a.y;
            const dist = Math.hypot(dx, dy) || 1e-9;
            const diff = (dist - s.rest) / dist;
            // move unpinned endpoints only
            const wA = s.pin[i]     ? 0 : 0.5;
            const wB = s.pin[i + 1] ? 0 : 0.5;

            a.x += wA * dx * diff;
            a.y += wA * dy * diff;
            b.x -= wB * dx * diff;
            b.y -= wB * dy * diff;

            // re-apply floor
            if (a.y < this.floorY) a.y = this.floorY;
            if (b.y < this.floorY) b.y = this.floorY;
          }
          // keep pins glued (numerical drift)
          s.pos[0].copy(left);
          s.pos[s.n - 1].copy(right);
          if (support && s.iSup >= 0) s.pos[s.iSup].copy(support);
        }
      } else {
        // For noTension mode, just keep pins in place and let gravity do its work
        s.pos[0].copy(left);
        s.pos[s.n - 1].copy(right);
        if (support && s.iSup >= 0) s.pos[s.iSup].copy(support);
      }
    }
  },

  // --- Update tube geometry from particles ---
  updateRopeMeshFromSim() {
    if (!this._ropeMesh) return;

    const tubularSegments = Math.min(220, Math.max(60, Math.floor(this.length * 40)));
    const radialSegments  = 12;
    const r = (this.diameter / 1000) / 2;
    if (r !== this._ropeRadius) this._ropeRadius = r;

    let pts;

    if (this.noTension) {
      // Use static floppy path when noTension is enabled
      const { S, left, right, support } = this.getSimAnchors();

      if (this.showSupport && support) {
        const xs = support.x, contactY = support.y;
        const yL = left.y, yR = right.y;

        const minLeft  = Math.abs(contactY - yL);
        const minRight = Math.abs(yR - contactY);
        const minTotal = minLeft + minRight;
        const totalL   = Math.max(this.length, minTotal);

        const slack  = totalL - minTotal;
        const Lleft  = minLeft  + slack * 0.5;
        const Lright = minRight + slack * 0.5;

        const dyL = contactY - yL;
        const dyR = yR - contactY;
        const SleftMax  = Math.sqrt(Math.max(0, Lleft  * Lleft  - dyL * dyL));
        const SrightMax = Math.sqrt(Math.max(0, Lright * Lright - dyR * dyR));

        const x0 = xs - SleftMax;
        const x2 = xs + SrightMax;

        const segL = Math.max(16, Math.floor(tubularSegments / 2));

        const leftPts  = this.floppyBetween(x0, yL, xs, contactY, Lleft,  segL);
        const rightPts = this.floppyBetween(xs, contactY, x2, yR, Lright, segL);
        pts = leftPts.concat(rightPts.slice(1));

      } else {
        pts = this.floppyBetween(-S/2, left.y, S/2, right.y, this.length, tubularSegments);
      }
    } else {
      // Use live particle positions (physics simulation)
      if (!this._sim) return;
      pts = this._sim.pos;
    }

    // Build geometry from pts
    const path = new THREE.CatmullRomCurve3(pts, false, 'catmullrom', 0.0);
    const geom = new THREE.TubeGeometry(path, tubularSegments, this._ropeRadius, radialSegments, false);

    if (this._ropeMesh.geometry) this._ropeMesh.geometry.dispose();
    this._ropeMesh.geometry = geom;

    geom.computeBoundingBox();
    R.lastBBox = geom.boundingBox ? geom.boundingBox.clone() : null;
  },


  updatePrice() {
    const basePerM = {
      double_braid: 3.8,
      kernmantle: 3.2,
      three_strand: 2.6
    }[this.type] || 3.0;

    const diaFactor = this.diameter/12; // 12mm baseline
    const spliceCount = (this.eyeStart ? 1 : 0) + (this.eyeEnd ? 1 : 0);
    const spliceCost = spliceCount * (6 + (this.spliceLength - 20) * 0.1);
    const matCost = basePerM * this.length * diaFactor;
    this.price = matCost + spliceCost;
  },

  // --- persistence via PHP endpoints ---
  async saveBuild() {
    const payload = {
      id: this.name ? undefined : undefined,
      name: this.name || undefined,
      params: {
        type: this.type, diameter: this.diameter, length: this.length, twist: this.twist,
        colorway: this.colorway, eyeStart: this.eyeStart, eyeEnd: this.eyeEnd,
        spliceLength: this.spliceLength, taper: this.taper
      },
      price: this.price
    };
    const res = await fetch('/projects/rope/api?action=save', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify(payload) });
    const j = await res.json();
    if (j.ok) { this.loadList(); alert('Saved build #' + j.id); }
  },

  async loadList() {
    const res = await fetch('/projects/rope/api?action=list');
    const j = await res.json();
    this.builds = j.builds || [];
  },

  async loadBuild(id) {
    const res = await fetch('/projects/rope/api?action=get&id=' + encodeURIComponent(id));
    if (!res.ok) { alert('Not found'); return; }
    const j = await res.json();
    if (j.params) {
      Object.assign(this, j.params);
      this.name = j.name || '';
      this.remesh();
      this.updatePrice();
    }
  }
});

// Register Alpine.js component
window.addEventListener('alpine:init', () => {
  Alpine.data('ropeBuilder', window.ropeBuilder);
});
</script>
<script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
</div>

<?php } // End of content output ?>
