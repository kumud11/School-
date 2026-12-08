/**
 * 3D Model Viewer - Three.js
 * Interactive models for Science, Maths, and Geography
 */

let scene, camera, renderer, controls;
let currentGroup = null;
let autoRotate = true;
let isWireframe = false;

function initViewer(containerId) {
    const container = document.getElementById(containerId);
    if (!container) return;

    // Scene
    scene = new THREE.Scene();
    scene.background = new THREE.Color(0x1a1a2e);

    // Camera
    const width = container.clientWidth;
    const height = container.clientHeight;
    camera = new THREE.PerspectiveCamera(45, width / height, 0.1, 1000);
    camera.position.set(5, 3, 8);
    camera.lookAt(0, 0, 0);

    // Renderer
    renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setSize(width, height);
    renderer.setPixelRatio(window.devicePixelRatio);
    renderer.shadowMap.enabled = true;
    container.appendChild(renderer.domElement);

    // Controls
    controls = new THREE.OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.05;
    controls.autoRotate = true;
    controls.autoRotateSpeed = 2.0;
    controls.minDistance = 2;
    controls.maxDistance = 20;

    // Lighting
    const ambientLight = new THREE.AmbientLight(0x404060);
    scene.add(ambientLight);

    const dirLight = new THREE.DirectionalLight(0xffffff, 1);
    dirLight.position.set(5, 10, 7);
    dirLight.castShadow = true;
    scene.add(dirLight);

    const fillLight = new THREE.DirectionalLight(0x8888ff, 0.5);
    fillLight.position.set(-5, 0, 5);
    scene.add(fillLight);

    const rimLight = new THREE.DirectionalLight(0xffffff, 0.3);
    rimLight.position.set(0, -5, -5);
    scene.add(rimLight);

    // Grid helper
    const gridHelper = new THREE.GridHelper(10, 20, 0x4444aa, 0x333366);
    gridHelper.position.y = -2;
    scene.add(gridHelper);

    // Handle resize
    window.addEventListener('resize', () => {
        const w = container.clientWidth;
        const h = container.clientHeight;
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
    });

    // Start animation loop
    animate();
}

function animate() {
    requestAnimationFrame(animate);
    controls.update();
    renderer.render(scene, camera);
}

function loadDemoModel(type) {
    // Clear previous model
    if (currentGroup) {
        scene.remove(currentGroup);
        currentGroup = null;
    }

    const group = new THREE.Group();

    switch(type) {
        case 'solar-system':
            createSolarSystem(group);
            document.getElementById('modelTitle').textContent = 'Solar System';
            document.getElementById('modelSubtitle').textContent = 'Science - Interactive 3D Model';
            break;
        case 'atom':
            createAtom(group);
            document.getElementById('modelTitle').textContent = 'Atomic Structure';
            document.getElementById('modelSubtitle').textContent = 'Science - Proton, Neutron, Electron';
            break;
        case 'geometry':
            createGeometryShapes(group);
            document.getElementById('modelTitle').textContent = 'Geometric Shapes';
            document.getElementById('modelSubtitle').textContent = 'Mathematics - 3D Geometry';
            break;
        case 'earth':
            createEarth(group);
            document.getElementById('modelTitle').textContent = 'Earth Globe';
            document.getElementById('modelSubtitle').textContent = 'Geography - Interactive Model';
            break;
        case 'human-body':
            createHumanBody(group);
            document.getElementById('modelTitle').textContent = 'Human Skeleton';
            document.getElementById('modelSubtitle').textContent = 'Science - Biology Model';
            break;
        default:
            createSolarSystem(group);
            break;
    }

    scene.add(group);
    currentGroup = group;
    
    // Center camera
    camera.position.set(6, 4, 8);
    controls.target.set(0, 0, 0);
    controls.update();
}

function loadSubjectModel(subjectId) {
    // Based on subject ID, load appropriate model
    const subjectMap = {
        1: 'solar-system',   // Class 1 Science
        2: 'geometry',       // Maths
        3: 'atom',          // Science
        4: 'earth',         // Social Studies
        5: 'human-body',    // Science
    };
    
    const modelType = subjectMap[subjectId % 5 + 1] || 'solar-system';
    loadDemoModel(modelType);
}

// Model Creation Functions
function createSolarSystem(group) {
    // Sun
    const sunGeo = new THREE.SphereGeometry(0.8, 32, 32);
    const sunMat = new THREE.MeshStandardMaterial({ 
        color: 0xffaa00, 
        emissive: 0xff5500,
        emissiveIntensity: 0.5
    });
    const sun = new THREE.Mesh(sunGeo, sunMat);
    group.add(sun);

    // Planets
    const colors = [0x888888, 0xffaa00, 0x4488ff, 0xff4400, 0xffff00];
    const sizes = [0.15, 0.12, 0.18, 0.16, 0.2];
    const distances = [1.5, 2.0, 2.8, 3.5, 4.2];

    for (let i = 0; i < 5; i++) {
        const planetGeo = new THREE.SphereGeometry(sizes[i], 16, 16);
        const planetMat = new THREE.MeshStandardMaterial({ color: colors[i] });
        const planet = new THREE.Mesh(planetGeo, planetMat);
        planet.position.x = distances[i];
        
        // Orbit ring
        const ringGeo = new THREE.RingGeometry(distances[i] - 0.02, distances[i] + 0.02, 64);
        const ringMat = new THREE.MeshBasicMaterial({ color: 0x4466aa, side: THREE.DoubleSide, transparent: true, opacity: 0.3 });
        const ring = new THREE.Mesh(ringGeo, ringMat);
        ring.rotation.x = Math.PI / 2;
        
        const planetGroup = new THREE.Group();
        planetGroup.add(planet);
        planetGroup.add(ring);
        group.add(planetGroup);
    }
}

function createAtom(group) {
    // Nucleus
    const nucleusGeo = new THREE.SphereGeometry(0.5, 24, 24);
    const nucleusMat = new THREE.MeshStandardMaterial({ color: 0xff4444, emissive: 0xcc0000, emissiveIntensity: 0.3 });
    const nucleus = new THREE.Mesh(nucleusGeo, nucleusMat);
    group.add(nucleus);

    // Electron orbits
    for (let i = 0; i < 3; i++) {
        const orbitGroup = new THREE.Group();
        const electron = new THREE.Mesh(
            new THREE.SphereGeometry(0.1, 8, 8),
            new THREE.MeshStandardMaterial({ color: 0x4488ff, emissive: 0x2244aa, emissiveIntensity: 0.5 })
        );
        electron.position.x = 1.5;
        orbitGroup.add(electron);
        
        // Orbit path
        const pathPoints = [];
        for (let j = 0; j <= 32; j++) {
            const angle = (j / 32) * Math.PI * 2;
            pathPoints.push(new THREE.Vector3(Math.cos(angle) * 1.5, Math.sin(angle) * 1.5, 0));
        }
        const pathGeo = new THREE.BufferGeometry().setFromPoints(pathPoints);
        const pathMat = new THREE.LineBasicMaterial({ color: 0x4466aa, transparent: true, opacity: 0.3 });
        const pathLine = new THREE.Line(pathGeo, pathMat);
        orbitGroup.add(pathLine);
        
        orbitGroup.rotation.x = i * Math.PI / 3;
        orbitGroup.rotation.z = i * Math.PI / 4;
        group.add(orbitGroup);
    }
}

function createGeometryShapes(group) {
    const shapes = [
        { type: 'box', color: 0x4488ff, pos: [-2.5, 0, 0], size: [0.8, 0.8, 0.8] },
        { type: 'sphere', color: 0x44ff88, pos: [0, 0, 0], size: [0.6] },
        { type: 'cylinder', color: 0xff8844, pos: [2.5, 0, 0], size: [0.5, 0.5, 0.9] },
        { type: 'cone', color: 0xff44ff, pos: [-1.2, -1.5, 1.5], size: [0.5, 0.8] },
        { type: 'torus', color: 0x44ffff, pos: [1.2, -1.5, -1.5], size: [0.5, 0.2] }
    ];

    shapes.forEach(s => {
        let mesh;
        if (s.type === 'box') {
            mesh = new THREE.Mesh(new THREE.BoxGeometry(...s.size), new THREE.MeshStandardMaterial({ color: s.color, wireframe: isWireframe }));
        } else if (s.type === 'sphere') {
            mesh = new THREE.Mesh(new THREE.SphereGeometry(s.size[0], 16, 16), new THREE.MeshStandardMaterial({ color: s.color, wireframe: isWireframe }));
        } else if (s.type === 'cylinder') {
            mesh = new THREE.Mesh(new THREE.CylinderGeometry(s.size[0], s.size[1], s.size[2], 16), new THREE.MeshStandardMaterial({ color: s.color, wireframe: isWireframe }));
        } else if (s.type === 'cone') {
            mesh = new THREE.Mesh(new THREE.ConeGeometry(s.size[0], s.size[1], 16), new THREE.MeshStandardMaterial({ color: s.color, wireframe: isWireframe }));
        } else if (s.type === 'torus') {
            mesh = new THREE.Mesh(new THREE.TorusGeometry(s.size[0], s.size[1], 12, 24), new THREE.MeshStandardMaterial({ color: s.color, wireframe: isWireframe }));
        }
        if (mesh) {
            mesh.position.set(s.pos[0], s.pos[1], s.pos[2]);
            group.add(mesh);
        }
    });
}

function createEarth(group) {
    // Simple earth-like sphere with gradient
    const geo = new THREE.SphereGeometry(1, 32, 32);
    const mat = new THREE.MeshStandardMaterial({ 
        color: 0x4488ff,
        emissive: 0x2244aa,
        emissiveIntensity: 0.1,
        roughness: 0.7,
        metalness: 0.1
    });
    const earth = new THREE.Mesh(geo, mat);
    group.add(earth);

    // Atmosphere glow
    const glowGeo = new THREE.SphereGeometry(1.05, 32, 32);
    const glowMat = new THREE.MeshBasicMaterial({ color: 0x4488ff, transparent: true, opacity: 0.15 });
    const glow = new THREE.Mesh(glowGeo, glowMat);
    group.add(glow);

    // Cloud ring
    const ringGeo = new THREE.TorusGeometry(1.3, 0.03, 16, 64);
    const ringMat = new THREE.MeshBasicMaterial({ color: 0xffffff, transparent: true, opacity: 0.2 });
    const ring = new THREE.Mesh(ringGeo, ringMat);
    ring.rotation.x = Math.PI / 4;
    group.add(ring);
}

function createHumanBody(group) {
    // Simplified skeleton
    // Torso
    const torso = new THREE.Mesh(
        new THREE.CylinderGeometry(0.5, 0.4, 1.2, 12),
        new THREE.MeshStandardMaterial({ color: 0xeecc88 })
    );
    torso.position.y = 0.6;
    group.add(torso);

    // Head
    const head = new THREE.Mesh(
        new THREE.SphereGeometry(0.3, 16, 16),
        new THREE.MeshStandardMaterial({ color: 0xeeddbb })
    );
    head.position.y = 1.4;
    group.add(head);

    // Arms
    [[-0.6, 0.8], [0.6, 0.8]].forEach(pos => {
        const arm = new THREE.Mesh(
            new THREE.CylinderGeometry(0.08, 0.06, 0.7),
            new THREE.MeshStandardMaterial({ color: 0xeecc88 })
        );
        arm.position.set(pos[0], pos[1], 0);
        arm.rotation.z = pos[0] < 0 ? 0.3 : -0.3;
        group.add(arm);
    });

    // Legs
    [[-0.2, -0.1], [0.2, -0.1]].forEach(pos => {
        const leg = new THREE.Mesh(
            new THREE.CylinderGeometry(0.1, 0.08, 0.7),
            new THREE.MeshStandardMaterial({ color: 0xddbb88 })
        );
        leg.position.set(pos[0], pos[1], 0);
        group.add(leg);
    });
}

// Controls
function resetView() {
    if (camera) {
        camera.position.set(5, 3, 8);
        controls.target.set(0, 0, 0);
        controls.update();
    }
}

function toggleWireframe() {
    isWireframe = !isWireframe;
    if (currentGroup) {
        currentGroup.traverse(child => {
            if (child.isMesh) {
                child.material.wireframe = isWireframe;
            }
        });
    }
}

function toggleAutoRotate() {
    if (controls) {
        controls.autoRotate = !controls.autoRotate;
    }
}

function takeScreenshot() {
    if (renderer) {
        renderer.render(scene, camera);
        const link = document.createElement('a');
        link.download = '3d-model-screenshot.png';
        link.href = renderer.domElement.toDataURL('image/png');
        link.click();
    }
}

function addToWhiteboard() {
    if (renderer) {
        renderer.render(scene, camera);
        const dataUrl = renderer.domElement.toDataURL('image/png');
        // Store in sessionStorage for whiteboard to pick up
        sessionStorage.setItem('3d_screenshot', dataUrl);
        window.location.href = '../whiteboard/index.php?import_3d=1';
    }
}
