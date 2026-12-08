<?php
/**
 * AI Video Assistant - Floating Widget for Teachers
 * Include this file in any teacher page to show a side-floating AI assistant
 * that can search the web for teaching content.
 *
 * Usage: <?php include 'ai_tutor_widget.php'; ?>
 */
?>
<!-- ===== AI Bot Floating Widget ===== -->
<style>
#kkAIBotToggle {
    position: fixed;
    bottom: 24px;
    right: 24px;
    width: 62px;
    height: 62px;
    border-radius: 50%;
    background: linear-gradient(135deg, #556ee6 0%, #6f42c1 100%);
    color: #fff;
    border: 3px solid #fff;
    box-shadow: 0 6px 20px rgba(85, 110, 230, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.7rem;
    cursor: pointer;
    z-index: 9999;
    transition: all 0.3s ease;
    animation: kkBotPulse 2.5s infinite;
}
#kkAIBotToggle:hover {
    transform: scale(1.1);
    box-shadow: 0 8px 28px rgba(85, 110, 230, 0.6);
}
#kkAIBotToggle .kk-typing-dot {
    width: 6px; height: 6px; border-radius: 50%;
    background: #fff; display: inline-block; margin: 0 2px;
    animation: kkDotBlink 1.2s infinite;
}
#kkAIBotToggle .kk-typing-dot:nth-child(2){ animation-delay: 0.2s; }
#kkAIBotToggle .kk-typing-dot:nth-child(3){ animation-delay: 0.4s; }
#kkAIBotToggle .kk-typing-dot:nth-child(4){ animation-delay: 0.6s; }
@keyframes kkBotPulse {
    0% { box-shadow: 0 6px 20px rgba(85,110,230,0.4); }
    50% { box-shadow: 0 6px 28px rgba(85,110,230,0.7); }
    100% { box-shadow: 0 6px 20px rgba(85,110,230,0.4); }
}
@keyframes kkDotBlink {
    0%,100% { opacity: 0.3; }
    50% { opacity: 1; }
}
#kkAIBotPanel {
    position: fixed;
    bottom: 100px;
    right: 24px;
    width: 380px;
    max-width: calc(100vw - 40px);
    height: 520px;
    max-height: calc(100vh - 130px);
    background: #fff;
    border-radius: 16px;
    box-shadow: 0 12px 40px rgba(0,0,0,0.2);
    z-index: 10000;
    display: none;
    flex-direction: column;
    overflow: hidden;
    border: 1px solid #e8ecf1;
}
#kkAIBotPanel.open { display: flex; }
#kkAIBotPanel .kk-bot-header {
    background: linear-gradient(135deg, #556ee6 0%, #6f42c1 100%);
    color: #fff;
    padding: 14px 18px;
    display: flex;
    align-items: center;
    gap: 12px;
}
#kkAIBotPanel .kk-bot-header .kk-bot-avatar {
    width: 42px; height: 42px; border-radius: 50%;
    background: rgba(255,255,255,0.2);
    display: flex; align-items: center; justify-content: center;
    font-size: 1.4rem;
}
#kkAIBotPanel .kk-bot-header .kk-bot-title { font-weight: 700; font-size: 0.95rem; }
#kkAIBotPanel .kk-bot-header .kk-bot-subtitle { font-size: 0.72rem; opacity: 0.85; }
#kkAIBotPanel .kk-bot-header .kk-bot-close {
    margin-left: auto; background: none; border: none; color: #fff;
    font-size: 1.4rem; cursor: pointer; line-height: 1;
}
#kkAIBotMessages {
    flex: 1;
    overflow-y: auto;
    padding: 16px;
    background: #f8f9fc;
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.kk-msg {
    max-width: 85%;
    padding: 10px 14px;
    border-radius: 14px;
    font-size: 0.85rem;
    line-height: 1.45;
    word-break: break-word;
}
.kk-msg-bot {
    align-self: flex-start;
    background: #fff;
    border: 1px solid #e8ecf1;
    border-bottom-left-radius: 4px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
}
.kk-msg-user {
    align-self: flex-end;
    background: #556ee6;
    color: #fff;
    border-bottom-right-radius: 4px;
}
.kk-msg .kk-result {
    margin-top: 8px;
    padding: 10px;
    background: #f8f9fc;
    border-radius: 8px;
    border-left: 3px solid #556ee6;
}
.kk-msg .kk-result a {
    color: #556ee6;
    font-weight: 600;
    text-decoration: none;
    font-size: 0.82rem;
}
.kk-msg .kk-result a:hover { text-decoration: underline; }
.kk-msg .kk-result p { margin: 4px 0 0; font-size: 0.78rem; color: #6c757d; }
.kk-typing-indicator {
    align-self: flex-start;
    background: #fff;
    border: 1px solid #e8ecf1;
    border-radius: 14px;
    border-bottom-left-radius: 4px;
    padding: 12px 16px;
    display: flex;
    gap: 4px;
}
.kk-typing-indicator span {
    width: 7px; height: 7px; border-radius: 50%;
    background: #556ee6; display: inline-block;
    animation: kkTyping 1s infinite;
}
.kk-typing-indicator span:nth-child(2){ animation-delay: 0.2s; }
.kk-typing-indicator span:nth-child(3){ animation-delay: 0.4s; }
@keyframes kkTyping {
    0%,100% { transform: translateY(0); opacity: 0.4; }
    50% { transform: translateY(-4px); opacity: 1; }
}
#kkAIBotPanel .kk-bot-input {
    padding: 12px;
    border-top: 1px solid #e8ecf1;
    display: flex;
    gap: 8px;
    background: #fff;
}
#kkAIBotPanel .kk-bot-input input {
    flex: 1;
    border: 1px solid #e8ecf1;
    border-radius: 20px;
    padding: 8px 14px;
    font-size: 0.85rem;
    outline: none;
}
#kkAIBotPanel .kk-bot-input input:focus { border-color: #556ee6; }
#kkAIBotPanel .kk-bot-input button {
    background: #556ee6;
    color: #fff;
    border: none;
    border-radius: 50%;
    width: 38px; height: 38px;
    display: flex; align-items: center; justify-content: center;
    font-size: 1rem; cursor: pointer;
    transition: all 0.2s;
}
#kkAIBotPanel .kk-bot-input button:hover { background: #4a5fd9; }
.kk-suggestion-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 0 16px 12px;
    background: #f8f9fc;
}
.kk-suggestion-chips .kk-chip {
    background: #fff;
    border: 1px solid #e8ecf1;
    border-radius: 16px;
    padding: 5px 12px;
    font-size: 0.75rem;
    color: #556ee6;
    cursor: pointer;
    transition: all 0.2s;
}
.kk-suggestion-chips .kk-chip:hover { background: #556ee6; color: #fff; border-color: #556ee6; }
</style>

<div id="kkAIBotToggle" onclick="kkToggleBot()" title="AI Teaching Assistant">
    <i class="bi bi-robot"></i>
</div>

<div id="kkAIBotPanel">
    <div class="kk-bot-header">
        <div class="kk-bot-avatar"><i class="bi bi-robot"></i></div>
        <div>
            <div class="kk-bot-title">KK AI Assistant</div>
            <div class="kk-bot-subtitle"><i class="bi bi-dot text-success"></i> Online &bull; Web Search</div>
        </div>
        <button class="kk-bot-close" onclick="kkToggleBot()">&times;</button>
    </div>
    <div id="kkAIBotMessages"></div>
    <div class="kk-suggestion-chips" id="kkChips">
        <span class="kk-chip" onclick="kkQuickAsk('Find teaching resources for')">Find resources</span>
        <span class="kk-chip" onclick="kkQuickAsk('Explain lesson plan for')">Lesson plan</span>
        <span class="kk-chip" onclick="kkQuickAsk('Get summary of')">Topic summary</span>
        <span class="kk-chip" onclick="kkQuickAsk('Search images for')">Images</span>
    </div>
    <div class="kk-bot-input">
        <input type="text" id="kkBotInput" placeholder="Search the web for teaching content..." onkeydown="if(event.key==='Enter')kkSendMsg()">
        <button onclick="kkSendMsg()" title="Send"><i class="bi bi-send-fill"></i></button>
    </div>
</div>

<script>
// ===== KK AI Bot Widget =====
let kkBotInitialized = false;

function kkToggleBot() {
    const panel = document.getElementById('kkAIBotPanel');
    const isOpen = panel.classList.toggle('open');
    if (isOpen && !kkBotInitialized) {
        kkBotInitialized = true;
        kkAddMessage('bot', 'Hello! I\'m your AI teaching assistant. 🤖<br>Ask me to find teaching content, resources, lesson ideas, or topic summaries from the web.');
    }
}

function kkAddMessage(type, html) {
    const container = document.getElementById('kkAIBotMessages');
    const div = document.createElement('div');
    div.className = 'kk-msg kk-msg-' + type;
    div.innerHTML = html;
    container.appendChild(div);
    container.scrollTop = container.scrollHeight;
}

function kkShowTyping() {
    const container = document.getElementById('kkAIBotMessages');
    const div = document.createElement('div');
    div.className = 'kk-typing-indicator';
    div.id = 'kkTyping';
    div.innerHTML = '<span></span><span></span><span></span>';
    container.appendChild(div);
    container.scrollTop = container.scrollHeight;
}

function kkHideTyping() {
    const el = document.getElementById('kkTyping');
    if (el) el.remove();
}

function kkQuickAsk(prefix) {
    const input = document.getElementById('kkBotInput');
    input.value = prefix + ' ';
    input.focus();
}

async function kkSendMsg() {
    const input = document.getElementById('kkBotInput');
    const query = input.value.trim();
    if (!query) return;

    kkAddMessage('user', kkEscapeHtml(query));
    input.value = '';
    kkShowTyping();

    try {
        const response = await fetch('ai_tutor_api.php?action=search&q=' + encodeURIComponent(query));
        const data = await response.json();

        kkHideTyping();
        if (data.success) {
            let html = '<strong>Here are some web results for:</strong> "' + kkEscapeHtml(query) + '"<br><br>';
            data.results.forEach(r => {
                html += '<div class="kk-result">';
                html += '<a href="' + kkEscapeHtml(r.url) + '" target="_blank" rel="noopener">' + kkEscapeHtml(r.title) + '</a>';
                if (r.description) html += '<p>' + kkEscapeHtml(r.description.substring(0, 150)) + '</p>';
                html += '</div>';
            });
            html += '<small class="text-muted">Tip: Click a result to open it in a new tab.</small>';
            kkAddMessage('bot', html);
        } else {
            kkAddMessage('bot', '😕 ' + kkEscapeHtml(data.message || 'No results found.'));
        }
    } catch (e) {
        kkHideTyping();
        kkAddMessage('bot', '⚠️ Sorry, I couldn\'t reach the search service. Please try again.');
    }
}

function kkEscapeHtml(str) {
    if (!str) return '';
    const div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}
</script>
