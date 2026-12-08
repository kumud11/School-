let canvas, ctx;
let workCanvas, workCtx;
let pageCanvas, pageCtx;
let logicalWidth = 1600;
let logicalHeight = 1000;
let zoom = 1;
let devicePixelRatio = 1;
let drawing = false;
let currentTool = 'pen';
let currentColor = '#000000';
let currentSize = 4;
let lastX = 0, lastY = 0;
let startX = 0, startY = 0;
let history = [];
let historyIndex = -1;
let pageType = 'blank';
let pagePatternVisible = true;
let loadedComposite = false;
let startTime = Date.now();
let canvasScroll = null;
let canvasStage = null;
let saveFormBound = false;
let initialized = false;
let isResizing = false;
let currentOpacity = 1;
let laserCanvas = null, laserCtx = null, laserPoints = [], laserRAF = null;

const MIN_ZOOM = 0.25;
const MAX_ZOOM = 3;
const MAX_HISTORY = 30;

function initWhiteboard(canvasId, options = {}) {
    if (initialized) return;

    canvas = document.getElementById(canvasId);
    if (!canvas) return;

    ctx = canvas.getContext('2d');
    canvasScroll = document.getElementById('canvasScroll');
    canvasStage = document.getElementById('canvasStage');
    logicalWidth = Math.max(1000, Math.min(1920, window.innerWidth - 180));
    logicalHeight = Math.max(700, Math.min(1200, window.innerHeight - 280));
    devicePixelRatio = window.devicePixelRatio || 1;
    currentColor = options.color || currentColor;
    currentSize = options.size || currentSize;
    pageType = options.pageType || 'blank';

    setupWorkCanvas(false);
    setupPageCanvas();
    resizeCanvas();
    bindSaveForm();

    window.addEventListener('resize', handleWindowResize);
    canvas.addEventListener('mousedown', startDraw);
    canvas.addEventListener('mousemove', draw);
    canvas.addEventListener('mouseup', endDraw);
    canvas.addEventListener('mouseout', endDraw);
    canvas.addEventListener('touchstart', handleTouch(startDraw), { passive: false });
    canvas.addEventListener('touchmove', handleTouch(draw), { passive: false });
    canvas.addEventListener('touchend', endDraw);
    canvas.addEventListener('touchcancel', endDraw);
    canvas.addEventListener('wheel', handleWheel, { passive: false });
    document.addEventListener('keydown', handleKeyboard);

    drawPagePattern();
    setTool(options.tool || 'pen');
    setPageType(pageType, false);
    saveState();
    startTime = Date.now();
    initialized = true;

    if (options.canvasData) {
        loadCanvasData(options.canvasData, function() { saveState(); });
    }

    if (options.import3d) {
        const imgData = sessionStorage.getItem('3d_screenshot');
        if (imgData) {
            setTimeout(function() {
                insertImageFromData(imgData);
                sessionStorage.removeItem('3d_screenshot');
            }, 500);
        }
    }
}

function getWorkPixelSize() {
    return {
        width: Math.max(1, Math.round(logicalWidth * devicePixelRatio)),
        height: Math.max(1, Math.round(logicalHeight * devicePixelRatio))
    };
}

function getPixelSize() {
    return {
        width: Math.max(1, Math.round(logicalWidth * zoom * devicePixelRatio)),
        height: Math.max(1, Math.round(logicalHeight * zoom * devicePixelRatio))
    };
}

function setupWorkCanvas(preserve) {
    const previous = workCanvas;
    const size = getWorkPixelSize();
    workCanvas = document.createElement('canvas');
    workCanvas.width = size.width;
    workCanvas.height = size.height;
    workCtx = workCanvas.getContext('2d');
    configureContext(workCtx, devicePixelRatio);

    if (preserve && previous && previous.width > 0 && previous.height > 0) {
        workCtx.save();
        workCtx.setTransform(1, 0, 0, 1, 0, 0);
        workCtx.drawImage(previous, 0, 0, previous.width, previous.height, 0, 0, workCanvas.width, workCanvas.height);
        workCtx.restore();
    }

    if (previous) {
        rescaleHistory(size.width, size.height);
    }
}

function setupPageCanvas() {
    const size = getWorkPixelSize();
    pageCanvas = document.createElement('canvas');
    pageCanvas.width = size.width;
    pageCanvas.height = size.height;
    pageCtx = pageCanvas.getContext('2d');
    configureContext(pageCtx, devicePixelRatio);
}

function configureContext(context, scale) {
    context.setTransform(scale, 0, 0, scale, 0, 0);
    context.lineCap = 'round';
    context.lineJoin = 'round';
}

function resizeCanvas() {
    if (!canvas || !ctx || !workCanvas) return;

    const size = getPixelSize();
    const cssWidth = Math.max(1, Math.round(logicalWidth * zoom));
    const cssHeight = Math.max(1, Math.round(logicalHeight * zoom));
    canvas.style.width = cssWidth + 'px';
    canvas.style.height = cssHeight + 'px';
    canvas.width = size.width;
    canvas.height = size.height;
    renderCanvas();
}

function renderCanvas() {
    if (!canvas || !ctx || !workCanvas || !pageCanvas) return;
    ctx.save();
    ctx.setTransform(1, 0, 0, 1, 0, 0);
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    ctx.imageSmoothingEnabled = true;
    ctx.imageSmoothingQuality = 'high';
    if (pagePatternVisible) {
        ctx.drawImage(pageCanvas, 0, 0, pageCanvas.width, pageCanvas.height, 0, 0, canvas.width, canvas.height);
    }
    ctx.drawImage(workCanvas, 0, 0, workCanvas.width, workCanvas.height, 0, 0, canvas.width, canvas.height);
    if (laserPoints.length) drawLaser(ctx, canvas.width, canvas.height);
    ctx.restore();
}

function drawLaser(targetCtx, w, h) {
    const now = Date.now();
    const LIFE = 1400;
    laserPoints = laserPoints.filter(p => now - p.t < LIFE);
    if (!laserPoints.length) return;
    const scaleX = w / logicalWidth;
    const scaleY = h / logicalHeight;
    targetCtx.save();
    for (let i = 1; i < laserPoints.length; i++) {
        const p0 = laserPoints[i - 1], p1 = laserPoints[i];
        const age = (now - p1.t) / LIFE;
        targetCtx.beginPath();
        targetCtx.moveTo(p0.x * scaleX, p0.y * scaleY);
        targetCtx.lineTo(p1.x * scaleX, p1.y * scaleY);
        targetCtx.strokeStyle = 'rgba(255, 40, 40, ' + (0.85 * (1 - age)).toFixed(3) + ')';
        targetCtx.lineWidth = 6 * zoom * (1 - age * 0.5);
        targetCtx.lineCap = 'round';
        targetCtx.shadowColor = 'rgba(255, 0, 0, 0.8)';
        targetCtx.shadowBlur = 12;
        targetCtx.stroke();
    }
    const tip = laserPoints[laserPoints.length - 1];
    targetCtx.beginPath();
    targetCtx.arc(tip.x * scaleX, tip.y * scaleY, 7 * zoom, 0, Math.PI * 2);
    targetCtx.fillStyle = 'rgba(255, 60, 60, 0.95)';
    targetCtx.shadowColor = 'rgba(255, 0, 0, 1)';
    targetCtx.shadowBlur = 18;
    targetCtx.fill();
    targetCtx.restore();
}

function startLaserLoop() {
    if (laserRAF) return;
    const loop = function() {
        renderCanvas();
        if (currentTool === 'laser' || laserPoints.length) {
            laserRAF = requestAnimationFrame(loop);
        } else {
            laserRAF = null;
        }
    };
    laserRAF = requestAnimationFrame(loop);
}

// Opacity control (reference: onlinewhiteboard.org OPACITY control)
function setOpacity(value, el) {
    currentOpacity = Math.min(1, Math.max(0.1, parseFloat(value) || 1));
    const label = document.getElementById('opacityValue');
    if (label) label.textContent = Math.round(currentOpacity * 100) + '%';
    document.querySelectorAll('.opacity-preset').forEach(function(b) { b.classList.remove('active'); });
    if (el) el.classList.add('active');
}

// Sticky notes — colored note placed on the board as part of the drawing layer
function placeSticky(x, y) {
    if (!workCtx) return;
    const text = prompt('Sticky note text:');
    if (text === null || text.trim() === '') return;
    saveState();
    const w = 170, pad = 12, fs = 14;
    const lines = [];
    let line = '';
    text.trim().split(/\s+/).forEach(function(word) {
        const test = line ? line + ' ' + word : word;
        if (workCtx.measureText(test).width > w - pad * 2 && line) { lines.push(line); line = word; }
        else line = test;
    });
    if (line) lines.push(line);
    workCtx.font = fs + 'px Arial';
    const h = pad * 2 + lines.length * (fs + 4);
    workCtx.save();
    workCtx.shadowColor = 'rgba(0,0,0,0.25)';
    workCtx.shadowBlur = 6;
    workCtx.shadowOffsetY = 3;
    workCtx.fillStyle = currentColor === '#000000' ? '#fff176' : currentColor;
    workCtx.fillRect(x, y, w, h);
    workCtx.restore();
    workCtx.fillStyle = '#333';
    workCtx.font = fs + 'px Arial';
    lines.forEach(function(l, i) { workCtx.fillText(l, x + pad, y + pad + fs + i * (fs + 4)); });
    renderCanvas();
}

function getPos(e) {
    const rect = canvas.getBoundingClientRect();
    const point = e.touches && e.touches[0] ? e.touches[0] : e.changedTouches && e.changedTouches[0] ? e.changedTouches[0] : e;
    const borderLeft = parseFloat(getComputedStyle(canvas).borderLeftWidth) || 0;
    const borderTop = parseFloat(getComputedStyle(canvas).borderTopWidth) || 0;
    return {
        x: Math.round((point.clientX - rect.left - borderLeft) / zoom),
        y: Math.round((point.clientY - rect.top - borderTop) / zoom)
    };
}

function handleTouch(fn) {
    return function(e) {
        e.preventDefault();
        const touch = e.touches && e.touches[0] ? e.touches[0] : e.changedTouches && e.changedTouches[0];
        if (!touch) return;
        fn({
            clientX: touch.clientX,
            clientY: touch.clientY,
            preventDefault: function() {}
        });
    };
}

function startDraw(e) {
    if (!canvas || !workCtx) return;
    if (e.type === 'mousedown' && e.button !== 0) return;

    const pos = getPos(e);
    lastX = pos.x;
    lastY = pos.y;
    startX = pos.x;
    startY = pos.y;

    if (currentTool === 'text') {
        placeText(pos.x, pos.y);
        return;
    }

    if (currentTool === 'sticky') {
        placeSticky(pos.x, pos.y);
        return;
    }

    if (currentTool === 'laser') {
        laserPoints.push({ x: pos.x, y: pos.y, t: Date.now() });
        return;
    }

    if (currentTool === 'rect' || currentTool === 'circle' || currentTool === 'line' || currentTool === 'arrow' || currentTool === 'eraser') {
        saveState();
    }
    drawing = true;
    canvas.style.cursor = 'crosshair';
}

function draw(e) {
    if (!drawing || !workCtx) return;
    if (e.preventDefault) e.preventDefault();

    const pos = getPos(e);

    if (currentTool === 'laser') {
        laserPoints.push({ x: pos.x, y: pos.y, t: Date.now() });
        lastX = pos.x;
        lastY = pos.y;
        renderCanvas();
        return;
    }

    if (currentTool === 'pen' || currentTool === 'marker' || currentTool === 'highlighter') {
        workCtx.beginPath();
        workCtx.moveTo(lastX, lastY);
        workCtx.lineTo(pos.x, pos.y);
        workCtx.strokeStyle = currentColor;
        workCtx.lineWidth = currentTool === 'highlighter' ? currentSize * 3 : currentTool === 'marker' ? currentSize * 1.5 : currentSize;
        workCtx.globalAlpha = currentOpacity * (currentTool === 'highlighter' ? 0.3 : 1);
        workCtx.stroke();
        workCtx.globalAlpha = 1;
    } else if (currentTool === 'eraser') {
        workCtx.save();
        workCtx.globalCompositeOperation = 'destination-out';
        workCtx.beginPath();
        workCtx.arc(pos.x, pos.y, currentSize * 5, 0, Math.PI * 2);
        workCtx.fillStyle = '#000';
        workCtx.fill();
        workCtx.restore();
    } else if (currentTool === 'rect' || currentTool === 'circle' || currentTool === 'line' || currentTool === 'arrow') {
        if (history[historyIndex]) {
            restoreHistory(historyIndex);
        }
        workCtx.beginPath();
        if (currentTool === 'rect') {
            workCtx.rect(startX, startY, pos.x - startX, pos.y - startY);
        } else if (currentTool === 'circle') {
            const radius = Math.sqrt(Math.pow(pos.x - startX, 2) + Math.pow(pos.y - startY, 2));
            workCtx.arc(startX, startY, radius, 0, Math.PI * 2);
        } else if (currentTool === 'line') {
            workCtx.moveTo(startX, startY);
            workCtx.lineTo(pos.x, pos.y);
        } else {
            const angle = Math.atan2(pos.y - startY, pos.x - startX);
            const headLen = 15;
            workCtx.moveTo(startX, startY);
            workCtx.lineTo(pos.x, pos.y);
            workCtx.moveTo(pos.x, pos.y);
            workCtx.lineTo(pos.x - headLen * Math.cos(angle - 0.3), pos.y - headLen * Math.sin(angle - 0.3));
            workCtx.moveTo(pos.x, pos.y);
            workCtx.lineTo(pos.x - headLen * Math.cos(angle + 0.3), pos.y - headLen * Math.sin(angle + 0.3));
        }
        workCtx.strokeStyle = currentColor;
        workCtx.lineWidth = currentSize;
        workCtx.globalAlpha = currentOpacity;
        workCtx.stroke();
        workCtx.globalAlpha = 1;
    }

    lastX = pos.x;
    lastY = pos.y;
    renderCanvas();
}

function endDraw() {
    if (!drawing) return;
    drawing = false;
    if (canvas) canvas.style.cursor = currentTool === 'text' ? 'text' : 'crosshair';
    if (currentTool !== 'text') {
        saveState();
    }
    renderCanvas();
}

function setTool(tool) {
    currentTool = tool;
    document.querySelectorAll('.toolbar-btn').forEach(function(b) {
        b.classList.remove('active');
    });
    const btnMap = {
        'pen': 'penBtn',
        'marker': 'markerBtn',
        'highlighter': 'highlighterBtn',
        'eraser': 'eraserBtn',
        'text': 'textBtn',
        'rect': 'rectBtn',
        'circle': 'circleBtn',
        'line': 'lineBtn',
        'arrow': 'arrowBtn',
        'laser': 'laserBtn',
        'sticky': 'stickyBtn'
    };
    const btn = document.getElementById(btnMap[tool]);
    if (btn) btn.classList.add('active');
    if (canvas) canvas.style.cursor = tool === 'text' ? 'text' : 'crosshair';
    if (tool !== 'laser') laserPoints = [];
    if (tool === 'laser') startLaserLoop();
}

function setColor(color, el) {
    currentColor = color;
    document.querySelectorAll('.color-swatch').forEach(function(s) {
        s.classList.remove('active');
    });
    if (el) el.classList.add('active');
}

function setSize(size, el) {
    currentSize = size;
    document.querySelectorAll('.size-dot').forEach(function(s) {
        s.classList.remove('active');
    });
    if (el) el.classList.add('active');
}

function setPageType(type, updateHistory) {
    pageType = type;
    const input = document.getElementById('pageTypeInput');
    if (input) input.value = type;
    document.querySelectorAll('.page-type-btn').forEach(function(b) {
        const isActive = b.getAttribute('onclick') === "setPageType('" + type + "')";
        b.classList.toggle('active', isActive);
    });

    if (canvasStage) {
        ['blank-page', 'line-page', 'two-line-page', 'four-line-page', 'graph-page', 'math-page'].forEach(function(className) {
            canvasStage.classList.remove(className);
        });
        canvasStage.classList.add(type + '-page');
    }

    drawPagePattern();
    if (updateHistory !== false) saveState();
}

function drawPagePattern() {
    if (!pageCtx) return;
    pageCtx.save();
    pageCtx.setTransform(devicePixelRatio, 0, 0, devicePixelRatio, 0, 0);
    pageCtx.clearRect(0, 0, logicalWidth, logicalHeight);
    pageCtx.fillStyle = '#ffffff';
    pageCtx.fillRect(0, 0, logicalWidth, logicalHeight);

    if (pageType === 'line') {
        pageCtx.strokeStyle = '#e5e7eb';
        pageCtx.lineWidth = 1;
        for (let y = 30; y < logicalHeight; y += 30) {
            pageCtx.beginPath();
            pageCtx.moveTo(0, y);
            pageCtx.lineTo(logicalWidth, y);
            pageCtx.stroke();
        }
    } else if (pageType === 'two-line') {
        pageCtx.strokeStyle = '#e5e7eb';
        pageCtx.lineWidth = 1;
        for (let y = 30; y < logicalHeight; y += 60) {
            pageCtx.beginPath();
            pageCtx.moveTo(0, y);
            pageCtx.lineTo(logicalWidth, y);
            pageCtx.stroke();
        }
    } else if (pageType === 'four-line') {
        for (let y = 30; y < logicalHeight; y += 60) {
            pageCtx.beginPath();
            pageCtx.moveTo(0, y);
            pageCtx.lineTo(logicalWidth, y);
            pageCtx.strokeStyle = '#e5e7eb';
            pageCtx.lineWidth = 1;
            pageCtx.stroke();
            pageCtx.beginPath();
            pageCtx.moveTo(0, y + 30);
            pageCtx.lineTo(logicalWidth, y + 30);
            pageCtx.strokeStyle = '#ffcccc';
            pageCtx.stroke();
            pageCtx.beginPath();
            pageCtx.moveTo(0, y + 45);
            pageCtx.lineTo(logicalWidth, y + 45);
            pageCtx.strokeStyle = '#e5e7eb';
            pageCtx.stroke();
        }
    } else if (pageType === 'graph') {
        pageCtx.strokeStyle = '#e5e7eb';
        pageCtx.lineWidth = 0.5;
        for (let x = 20; x < logicalWidth; x += 20) {
            pageCtx.beginPath();
            pageCtx.moveTo(x, 0);
            pageCtx.lineTo(x, logicalHeight);
            pageCtx.stroke();
        }
        for (let y = 20; y < logicalHeight; y += 20) {
            pageCtx.beginPath();
            pageCtx.moveTo(0, y);
            pageCtx.lineTo(logicalWidth, y);
            pageCtx.stroke();
        }
    } else if (pageType === 'math') {
        const cellSize = 56;
        const margin = 56;
        const topPadding = 20;
        pageCtx.strokeStyle = '#b9c8d8';
        pageCtx.lineWidth = 1;
        pageCtx.lineJoin = 'round';
        pageCtx.beginPath();
        for (let x = margin; x <= logicalWidth; x += cellSize) {
            pageCtx.moveTo(x, topPadding);
            pageCtx.lineTo(x, logicalHeight);
        }
        for (let y = topPadding; y <= logicalHeight; y += cellSize) {
            pageCtx.moveTo(margin, y);
            pageCtx.lineTo(logicalWidth, y);
        }
        pageCtx.stroke();
        pageCtx.strokeStyle = '#e58f8f';
        pageCtx.lineWidth = 2;
        pageCtx.beginPath();
        pageCtx.moveTo(margin - 12, topPadding);
        pageCtx.lineTo(margin - 12, logicalHeight);
        pageCtx.stroke();
    }

    pageCtx.restore();
    renderCanvas();
}

function placeText(x, y) {
    const text = prompt('Enter text:');
    if (!text || !workCtx) return;
    workCtx.save();
    workCtx.setTransform(devicePixelRatio, 0, 0, devicePixelRatio, 0, 0);
    workCtx.font = currentSize * 5 + 'px Arial, sans-serif';
    workCtx.fillStyle = currentColor;
    workCtx.fillText(text, x, y);
    workCtx.restore();
    saveState();
    renderCanvas();
}

function clearBoard() {
    if (!confirm('Clear the entire board?') || !workCtx) return;
    saveState();
    workCtx.save();
    workCtx.setTransform(1, 0, 0, 1, 0, 0);
    workCtx.clearRect(0, 0, workCanvas.width, workCanvas.height);
    workCtx.restore();
    renderCanvas();
}

function rescaleHistory(width, height) {
    history = history.map(function(entry) {
        var snapshot = entry.canvas || entry;
        if (snapshot.width === width && snapshot.height === height) {
            return entry;
        }
        var scaled = document.createElement('canvas');
        scaled.width = width;
        scaled.height = height;
        scaled.getContext('2d').drawImage(snapshot, 0, 0, width, height);
        if (entry.canvas) {
            entry.canvas = scaled;
        }
        return entry;
    });
}

function restoreHistory(index) {
    if (!workCtx || !history[index]) return;
    var entry = history[index];
    var snap = entry.canvas || entry;
    workCtx.save();
    workCtx.setTransform(1, 0, 0, 1, 0, 0);
    workCtx.clearRect(0, 0, workCanvas.width, workCanvas.height);
    workCtx.drawImage(snap, 0, 0, workCanvas.width, workCanvas.height);
    workCtx.restore();
    if (entry.pageType && entry.pageType !== pageType) {
        pageType = entry.pageType;
        var input = document.getElementById('pageTypeInput');
        if (input) input.value = pageType;
        document.querySelectorAll('.page-type-btn').forEach(function(b) {
            var isActive = b.getAttribute('onclick') === "setPageType('" + pageType + "')";
            b.classList.toggle('active', isActive);
        });
        if (canvasStage) {
            ['blank-page', 'line-page', 'two-line-page', 'four-line-page', 'graph-page', 'math-page'].forEach(function(className) {
                canvasStage.classList.remove(className);
            });
            canvasStage.classList.add(pageType + '-page');
        }
        drawPagePattern();
    }
    if (entry.tool) {
        currentTool = entry.tool;
        document.querySelectorAll('.toolbar-btn').forEach(function(b) { b.classList.remove('active'); });
        var btnMap = {
            'pen': 'penBtn', 'marker': 'markerBtn', 'highlighter': 'highlighterBtn',
            'eraser': 'eraserBtn', 'text': 'textBtn', 'rect': 'rectBtn',
            'circle': 'circleBtn', 'line': 'lineBtn', 'arrow': 'arrowBtn'
        };
        var btn = document.getElementById(btnMap[currentTool]);
        if (btn) btn.classList.add('active');
        if (canvas) canvas.style.cursor = currentTool === 'text' ? 'text' : 'crosshair';
    }
    if (entry.color) {
        currentColor = entry.color;
        document.querySelectorAll('.color-swatch').forEach(function(s) { s.classList.remove('active'); });
        document.querySelectorAll('.color-swatch').forEach(function(s) {
            if (s.getAttribute('onclick') === "setColor('" + currentColor + "', this)") {
                s.classList.add('active');
            }
        });
    }
    if (entry.size) {
        currentSize = entry.size;
        document.querySelectorAll('.size-dot').forEach(function(s) { s.classList.remove('active'); });
        document.querySelectorAll('.size-dot').forEach(function(s) {
            var onclick = s.getAttribute('onclick') || '';
            var match = onclick.match(/setSize\((\d+)/);
            if (match && parseInt(match[1]) === currentSize) s.classList.add('active');
        });
    }
    renderCanvas();
}

function undo() {
    if (historyIndex > 0) {
        historyIndex--;
        restoreHistory(historyIndex);
    }
}

function redo() {
    if (historyIndex < history.length - 1) {
        historyIndex++;
        restoreHistory(historyIndex);
    }
}

function saveState() {
    if (!workCtx || !workCanvas) return;
    historyIndex++;
    history = history.slice(0, historyIndex);
    var snapshot = document.createElement('canvas');
    snapshot.width = workCanvas.width;
    snapshot.height = workCanvas.height;
    snapshot.getContext('2d').drawImage(workCanvas, 0, 0);
    history.push({
        canvas: snapshot,
        pageType: pageType,
        tool: currentTool,
        color: currentColor,
        size: currentSize
    });
    if (history.length > MAX_HISTORY) {
        history.shift();
        historyIndex--;
    }
}

function insertImage() {
    const input = document.createElement('input');
    input.type = 'file';
    input.accept = 'image/*';
    input.onchange = function(e) {
        const file = e.target.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = function(ev) {
            insertImageFromData(ev.target.result);
        };
        reader.readAsDataURL(file);
    };
    input.click();
}

function insertImageFromData(dataUrl) {
    const img = new Image();
    img.onload = function() {
        if (!workCtx) return;
        saveState();
        const scale = Math.min(logicalWidth / img.width, logicalHeight / img.height, 0.8);
        const w = img.width * scale;
        const h = img.height * scale;
        const x = (logicalWidth - w) / 2;
        const y = (logicalHeight - h) / 2;
        workCtx.drawImage(img, x, y, w, h);
        renderCanvas();
    };
    img.src = dataUrl;
}

function getBoardData() {
    if (!workCanvas || !pageCanvas) return canvas.toDataURL('image/png');
    const composite = document.createElement('canvas');
    composite.width = workCanvas.width;
    composite.height = workCanvas.height;
    const cctx = composite.getContext('2d');
    cctx.drawImage(pageCanvas, 0, 0);
    cctx.drawImage(workCanvas, 0, 0);
    return composite.toDataURL('image/png');
}

function saveAsImage() {
    const link = document.createElement('a');
    link.download = 'whiteboard_' + Date.now() + '.png';
    link.href = getBoardData();
    link.click();
}

function saveAsPDF() {
    const imgData = getBoardData();
    const printWindow = window.open('', '_blank');
    if (!printWindow) return;
    printWindow.document.write('<html><head><title>Whiteboard</title><style>body{margin:0;padding:20px;text-align:center;}img{max-width:100%;height:auto;}@media print{body{padding:0;}img{max-width:100%;}}</style></head><body><img src="' + imgData + '" onload="window.print();window.close();"></body></html>');
    printWindow.document.close();
}

function previewBoard() {
    const imgData = getBoardData();
    const previewWindow = window.open('', 'Preview', 'width=800,height=600');
    if (!previewWindow) return;
    previewWindow.document.write('<html><head><title>Whiteboard Preview</title><style>body{display:flex;justify-content:center;align-items:center;min-height:100vh;margin:0;background:#f5f5f5;}img{max-width:90%;max-height:90vh;box-shadow:0 4px 20px rgba(0,0,0,0.15);border-radius:8px;}</style></head><body><img src="' + imgData + '" alt="Whiteboard Preview"></body></html>');
    previewWindow.document.close();
}

function handleKeyboard(e) {
    const target = e.target;
    const tagName = target && target.tagName ? target.tagName.toLowerCase() : '';
    if (tagName === 'input' || tagName === 'textarea' || tagName === 'select') return;

    if (e.ctrlKey && e.key === 'z') {
        undo();
        e.preventDefault();
    } else if (e.ctrlKey && e.key === 'y') {
        redo();
        e.preventDefault();
    } else if (e.ctrlKey && (e.key === '+' || e.key === '=')) {
        zoomIn();
        e.preventDefault();
    } else if (e.ctrlKey && e.key === '-') {
        zoomOut();
        e.preventDefault();
    } else if (e.key === 'Escape') {
        endDraw();
    } else if (e.key === '?') {
        showShortcuts();
        e.preventDefault();
    } else {
        const keyTool = {
            'p': 'pen', 'e': 'eraser', 't': 'text', 'r': 'rect', 'o': 'circle',
            'l': 'line', 'a': 'arrow', 'n': 'sticky', 'k': 'laser', 'i': null,
            'h': 'highlighter', 'm': 'marker', 's': 'sticky'
        };
        const k = e.key.toLowerCase();
        if (k === 'i') { insertImage(); e.preventDefault(); }
        else if (keyTool[k]) { setTool(keyTool[k]); e.preventDefault(); }
    }
}

function showShortcuts() {
    let modal = document.getElementById('wbShortcutsModal');
    if (!modal) {
        modal = document.createElement('div');
        modal.className = 'modal fade';
        modal.id = 'wbShortcutsModal';
        modal.tabIndex = -1;
        modal.innerHTML = `
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h5 class="modal-title"><i class="bi bi-keyboard me-2"></i>Keyboard Shortcuts</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-0">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light"><tr><th>Action</th><th>Shortcut</th></tr></thead>
                            <tbody>
                                <tr><td>Pen</td><td><kbd>P</kbd></td></tr>
                                <tr><td>Marker</td><td><kbd>M</kbd></td></tr>
                                <tr><td>Highlighter</td><td><kbd>H</kbd></td></tr>
                                <tr><td>Eraser</td><td><kbd>E</kbd></td></tr>
                                <tr><td>Text</td><td><kbd>T</kbd></td></tr>
                                <tr><td>Rectangle</td><td><kbd>R</kbd></td></tr>
                                <tr><td>Circle / Ellipse</td><td><kbd>O</kbd></td></tr>
                                <tr><td>Line</td><td><kbd>L</kbd></td></tr>
                                <tr><td>Arrow</td><td><kbd>A</kbd></td></tr>
                                <tr><td>Sticky Note</td><td><kbd>N</kbd> / <kbd>S</kbd></td></tr>
                                <tr><td>Laser Pointer</td><td><kbd>K</kbd></td></tr>
                                <tr><td>Insert Image</td><td><kbd>I</kbd></td></tr>
                                <tr><td>Media Library</td><td>Toolbar icon</td></tr>
                                <tr><td>Undo / Redo</td><td><kbd>Ctrl+Z</kbd> / <kbd>Ctrl+Y</kbd></td></tr>
                                <tr><td>Zoom In / Out</td><td><kbd>Ctrl +</kbd> / <kbd>Ctrl -</kbd></td></tr>
                                <tr><td>Cancel current action</td><td><kbd>Esc</kbd></td></tr>
                                <tr><td>Show this panel</td><td><kbd>?</kbd></td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>`;
        document.body.appendChild(modal);
    }
    new bootstrap.Modal(modal).show();
}

function loadCanvasData(dataJson, onLoaded) {
    if (!dataJson || !workCtx) return;
    var source = dataJson;
    try {
        if (source.trim().charAt(0) === '{') {
            var parsed = JSON.parse(source);
            source = parsed.image || parsed.data || parsed.canvasData || source;
        }
    } catch (e) {}

    var img = new Image();
    img.onload = function() {
        var scale = Math.min(logicalWidth / img.width, logicalHeight / img.height);
        var w = img.width * scale;
        var h = img.height * scale;
        var x = (logicalWidth - w) / 2;
        var y = (logicalHeight - h) / 2;
        workCtx.save();
        workCtx.setTransform(1, 0, 0, 1, 0, 0);
        workCtx.clearRect(0, 0, workCanvas.width, workCanvas.height);
        workCtx.restore();
        workCtx.drawImage(img, x, y, w, h);
        renderCanvas();
        if (typeof onLoaded === 'function') onLoaded();
    };
    img.src = source.indexOf('data:image/') === 0 ? source : 'data:image/png;base64,' + source;
}

function handleWindowResize() {
    if (isResizing) return;
    isResizing = true;
    const nextPixelRatio = window.devicePixelRatio || 1;
    if (nextPixelRatio !== devicePixelRatio) {
        devicePixelRatio = nextPixelRatio;
        setupWorkCanvas(true);
        setupPageCanvas();
        drawPagePattern();
    }
    resizeCanvas();
    isResizing = false;
}

function setZoom(nextZoom, clientX, clientY) {
    if (!canvas || !canvasScroll) return;
    const oldZoom = zoom;
    const next = Math.max(MIN_ZOOM, Math.min(MAX_ZOOM, Number(nextZoom) || 1));
    if (Math.abs(next - oldZoom) < 0.001) return;

    const oldRect = canvas.getBoundingClientRect();
    const hasAnchor = typeof clientX === 'number' && typeof clientY === 'number';
    const anchorX = hasAnchor ? (clientX - oldRect.left - parseFloat(getComputedStyle(canvas).borderLeftWidth) || 0) / oldZoom : logicalWidth / 2;
    const anchorY = hasAnchor ? (clientY - oldRect.top - parseFloat(getComputedStyle(canvas).borderTopWidth) || 0) / oldZoom : logicalHeight / 2;

    zoom = next;
    resizeCanvas();
    updateZoomLabel();

    if (hasAnchor) {
        const newRect = canvas.getBoundingClientRect();
        canvasScroll.scrollLeft += newRect.left - oldRect.left + anchorX * (zoom - oldZoom);
        canvasScroll.scrollTop += newRect.top - oldRect.top + anchorY * (zoom - oldZoom);
    }
}

function zoomIn() {
    setZoom(zoom * 1.2);
}

function zoomOut() {
    setZoom(zoom / 1.2);
}

function resetZoom() {
    setZoom(1);
    if (canvasScroll) {
        canvasScroll.scrollLeft = 0;
        canvasScroll.scrollTop = 0;
    }
}

function updateZoomLabel() {
    const label = document.getElementById('zoomValue');
    if (label) label.textContent = Math.round(zoom * 100) + '%';
}

function handleWheel(e) {
    if (!e.ctrlKey && !e.metaKey) return;
    e.preventDefault();
    setZoom(zoom * (e.deltaY < 0 ? 1.1 : 0.9), e.clientX, e.clientY);
}

function bindSaveForm() {
    const form = document.getElementById('saveForm');
    if (!form || saveFormBound) return;
    form.addEventListener('submit', function() {
        const data = getBoardData();
        const whiteboardData = document.getElementById('whiteboardData');
        const canvasJson = document.getElementById('canvasJson');
        const duration = document.getElementById('duration');
        if (whiteboardData) whiteboardData.value = data;
        if (canvasJson) canvasJson.value = data;
        if (duration) duration.value = Math.floor((Date.now() - startTime) / 1000);
    });
    saveFormBound = true;
}
