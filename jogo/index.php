<?php
declare(strict_types=1);

session_start();

if (!isset($_SESSION['snake_best_score'])) {
    $_SESSION['snake_best_score'] = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['action'] ?? '') === 'score') {
    header('Content-Type: application/json; charset=utf-8');

    $payload = json_decode((string) file_get_contents('php://input'), true);
    $score = isset($payload['score']) ? (int) $payload['score'] : 0;

    if ($score > $_SESSION['snake_best_score']) {
        $_SESSION['snake_best_score'] = $score;
    }

    echo json_encode([
        'bestScore' => $_SESSION['snake_best_score'],
    ], JSON_UNESCAPED_SLASHES);

    exit;
}

$bestScore = (int) $_SESSION['snake_best_score'];
?><!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jogo da Cobra em PHP</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <main class="stage">
        <div class="game-shell">
            <header class="topbar">
                <div class="score-chip" aria-label="Pontuacao atual">
                    <span class="apple-icon" aria-hidden="true">
                        <svg viewBox="0 0 32 32" role="img" aria-hidden="true">
                            <path d="M17.5 6.2c1.4-2.2 4-2.7 5.5-2.4-.3 2.1-2 3.8-4.6 4.3-1.1.2-1.4-.5-.9-1.9Z" fill="#74d45a"/>
                            <path d="M12.2 5.7c1.8.2 3.1.8 3.8 1.8.4.6 0 1.3-.8 1.3-2.3-.1-4.1-1.3-4.7-3.1.4-.1 1-.1 1.7 0Z" fill="#63c14d"/>
                            <path d="M15.8 8.4c6.1 0 12 3.8 12 11.5 0 6.3-4.6 10.8-11.7 10.8C8.8 30.7 4 26 4 19.8 4 12.3 9.8 8.4 15.8 8.4Z" fill="#f2461f"/>
                            <circle cx="12.5" cy="12.7" r="2.2" fill="rgba(255,255,255,0.28)"/>
                            <rect x="15" y="3.6" width="2.3" height="5.7" rx="1.1" fill="#7e4f1c"/>
                        </svg>
                    </span>
                    <span id="score">0</span>
                </div>
            </header>

            <div class="board-wrap" id="board-wrap">
                <canvas id="game" width="544" height="480" aria-label="Tabuleiro do jogo da cobra"></canvas>
                <div class="overlay hidden" id="overlay">
                    <div class="overlay-card">
                        <h2 class="overlay-title" id="overlay-title">Fim de jogo</h2>
                        <p class="overlay-text" id="overlay-text">Clique no tabuleiro para jogar novamente.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="status-bar">
            <div class="status-pill">Recorde: <span id="best-score"><?= $bestScore ?></span></div>
        </div>

        <div class="touch-controls" aria-label="Controles de toque">
            <div class="touch-grid">
                <button class="touch-button empty" type="button" tabindex="-1" aria-hidden="true"></button>
                <button class="touch-button" data-direction="up" type="button" aria-label="Mover para cima">↑</button>
                <button class="touch-button empty" type="button" tabindex="-1" aria-hidden="true"></button>
                <button class="touch-button" data-direction="left" type="button" aria-label="Mover para esquerda">←</button>
                <button class="touch-button" data-direction="down" type="button" aria-label="Mover para baixo">↓</button>
                <button class="touch-button" data-direction="right" type="button" aria-label="Mover para direita">→</button>
            </div>
        </div>

        <p class="hint">Setas movem, espaco pausa e clique no tabuleiro reinicia.</p>
    </main>

    <script>
        const canvas = document.getElementById('game');
        const ctx = canvas.getContext('2d');
        const scoreEl = document.getElementById('score');
        const bestScoreEl = document.getElementById('best-score');
        const overlay = document.getElementById('overlay');
        const overlayTitle = document.getElementById('overlay-title');
        const overlayText = document.getElementById('overlay-text');
        const boardWrap = document.getElementById('board-wrap');

        const columns = 17;
        const rows = 15;
        const tileSize = 32;
        const baseTick = 160;

        let snake = [];
        let food;
        let direction = { x: 1, y: 0 };
        let queuedDirection = { x: 1, y: 0 };
        let score = 0;
        let loopId = null;
        let isRunning = false;
        let isPaused = false;
        let isGameOver = false;

        function createInitialSnake() {
            return [
                { x: 4, y: 7 },
                { x: 3, y: 7 },
                { x: 2, y: 7 },
            ];
        }

        function resetGame() {
            snake = createInitialSnake();
            direction = { x: 1, y: 0 };
            queuedDirection = { x: 1, y: 0 };
            score = 0;
            isRunning = false;
            isPaused = false;
            isGameOver = false;
            scoreEl.textContent = '0';
            food = spawnFood();
            hideOverlay();
            stopLoop();
            draw();
        }

        function startGame() {
            if (isRunning) {
                return;
            }

            if (isGameOver) {
                resetGame();
            }

            isRunning = true;
            isPaused = false;
            isGameOver = false;
            hideOverlay();
            startLoop();
        }

        function stopLoop() {
            if (loopId !== null) {
                clearInterval(loopId);
                loopId = null;
            }
        }

        function startLoop() {
            stopLoop();
            loopId = setInterval(step, Math.max(72, baseTick - score * 3));
        }

        function togglePause() {
            if (isGameOver) {
                startGame();
                return;
            }

            if (!isRunning && !isPaused) {
                startGame();
                return;
            }

            if (isPaused) {
                isPaused = false;
                isRunning = true;
                hideOverlay();
                startLoop();
                return;
            }

            isPaused = true;
            isRunning = false;
            stopLoop();
            showOverlay('Pausado', 'Aperte espaco ou clique no tabuleiro para continuar.');
        }

        function step() {
            if (!isRunning || isPaused) {
                return;
            }

            direction = queuedDirection;

            const nextHead = {
                x: snake[0].x + direction.x,
                y: snake[0].y + direction.y,
            };

            const willEat = nextHead.x === food.x && nextHead.y === food.y;
            const collisionBody = willEat ? snake : snake.slice(0, -1);

            const hitWall =
                nextHead.x < 0 ||
                nextHead.y < 0 ||
                nextHead.x >= columns ||
                nextHead.y >= rows;

            const hitSelf = collisionBody.some((segment) => segment.x === nextHead.x && segment.y === nextHead.y);

            if (hitWall || hitSelf) {
                endGame();
                return;
            }

            snake.unshift(nextHead);

            if (willEat) {
                score += 1;
                scoreEl.textContent = String(score);
                food = spawnFood();
                startLoop();
            } else {
                snake.pop();
            }

            draw();
        }

        function endGame() {
            isRunning = false;
            isPaused = false;
            isGameOver = true;
            stopLoop();
            showOverlay('Fim de jogo', `Voce marcou ${score}. Clique no tabuleiro para jogar de novo.`);
            draw();
            saveScore(score);
        }

        function spawnFood() {
            let nextFood;

            do {
                nextFood = {
                    x: Math.floor(Math.random() * columns),
                    y: Math.floor(Math.random() * rows),
                };
            } while (snake.some((segment) => segment.x === nextFood.x && segment.y === nextFood.y));

            return nextFood;
        }

        function draw() {
            drawBoard();
            drawFood(food);
            drawSnake();
        }

        function drawBoard() {
            for (let y = 0; y < rows; y += 1) {
                for (let x = 0; x < columns; x += 1) {
                    ctx.fillStyle = (x + y) % 2 === 0 ? '#b5df4d' : '#addb46';
                    ctx.fillRect(x * tileSize, y * tileSize, tileSize, tileSize);
                }
            }
        }

        function drawSnake() {
            const centers = snake.map((segment) => ({
                x: segment.x * tileSize + tileSize / 2,
                y: segment.y * tileSize + tileSize / 2,
            }));

            if (centers.length > 1) {
                ctx.lineCap = 'round';
                ctx.lineJoin = 'round';
                ctx.lineWidth = tileSize * 0.78;
                ctx.strokeStyle = '#4d74e6';
                ctx.beginPath();
                ctx.moveTo(centers[0].x, centers[0].y);

                for (let i = 1; i < centers.length; i += 1) {
                    ctx.lineTo(centers[i].x, centers[i].y);
                }

                ctx.stroke();

                ctx.lineWidth = tileSize * 0.18;
                ctx.strokeStyle = '#3658c1';
                ctx.beginPath();
                ctx.moveTo(centers[0].x, centers[0].y + tileSize * 0.18);

                for (let i = 1; i < centers.length; i += 1) {
                    ctx.lineTo(centers[i].x, centers[i].y + tileSize * 0.18);
                }

                ctx.stroke();
            }

            drawHead(centers[0]);
        }

        function drawHead(headCenter) {
            ctx.fillStyle = '#4d74e6';
            ctx.beginPath();
            ctx.arc(headCenter.x, headCenter.y, tileSize * 0.45, 0, Math.PI * 2);
            ctx.fill();

            ctx.fillStyle = '#3658c1';
            ctx.beginPath();
            ctx.arc(headCenter.x + tileSize * 0.18, headCenter.y + tileSize * 0.06, tileSize * 0.11, 0, Math.PI * 2);
            ctx.fill();

            const eyeOffsets = getEyeOffsets();
            eyeOffsets.forEach((offset) => {
                ctx.fillStyle = '#ffffff';
                ctx.beginPath();
                ctx.arc(headCenter.x + offset.x, headCenter.y + offset.y, tileSize * 0.16, 0, Math.PI * 2);
                ctx.fill();

                ctx.fillStyle = '#2e3c96';
                ctx.beginPath();
                ctx.arc(
                    headCenter.x + offset.x + offset.px,
                    headCenter.y + offset.y + offset.py,
                    tileSize * 0.07,
                    0,
                    Math.PI * 2
                );
                ctx.fill();
            });
        }

        function getEyeOffsets() {
            if (direction.x === 1) {
                return [
                    { x: 5, y: -9, px: 2, py: 0 },
                    { x: 5, y: 9, px: 2, py: 0 },
                ];
            }

            if (direction.x === -1) {
                return [
                    { x: -5, y: -9, px: -2, py: 0 },
                    { x: -5, y: 9, px: -2, py: 0 },
                ];
            }

            if (direction.y === -1) {
                return [
                    { x: -9, y: -5, px: 0, py: -2 },
                    { x: 9, y: -5, px: 0, py: -2 },
                ];
            }

            return [
                { x: -9, y: 5, px: 0, py: 2 },
                { x: 9, y: 5, px: 0, py: 2 },
            ];
        }

        function drawFood(position) {
            const centerX = position.x * tileSize + tileSize / 2;
            const centerY = position.y * tileSize + tileSize / 2 + 1;

            ctx.fillStyle = '#f2461f';
            ctx.beginPath();
            ctx.arc(centerX - 4, centerY + 1, 8, 0, Math.PI * 2);
            ctx.arc(centerX + 4, centerY + 1, 10, 0, Math.PI * 2);
            ctx.arc(centerX, centerY + 6, 9, 0, Math.PI * 2);
            ctx.fill();

            ctx.fillStyle = 'rgba(255,255,255,0.22)';
            ctx.beginPath();
            ctx.arc(centerX - 5, centerY - 3, 4, 0, Math.PI * 2);
            ctx.fill();

            ctx.strokeStyle = '#7d4e1d';
            ctx.lineWidth = 2.6;
            ctx.beginPath();
            ctx.moveTo(centerX + 1, centerY - 9);
            ctx.lineTo(centerX + 3, centerY - 15);
            ctx.stroke();

            ctx.fillStyle = '#6fcd4f';
            ctx.beginPath();
            ctx.ellipse(centerX + 7, centerY - 11, 6, 3.5, -0.35, 0, Math.PI * 2);
            ctx.fill();
        }

        function setDirection(next) {
            const blocked = next.x === -direction.x && next.y === -direction.y;

            if (blocked) {
                return;
            }

            queuedDirection = next;

            if (!isRunning && !isPaused && !isGameOver) {
                startGame();
            }
        }

        function showOverlay(title, text) {
            overlayTitle.textContent = title;
            overlayText.textContent = text;
            overlay.classList.remove('hidden');
        }

        function hideOverlay() {
            overlay.classList.add('hidden');
        }

        async function saveScore(currentScore) {
            try {
                const response = await fetch('?action=score', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({ score: currentScore }),
                });

                if (!response.ok) {
                    return;
                }

                const data = await response.json();

                if (typeof data.bestScore === 'number') {
                    bestScoreEl.textContent = String(data.bestScore);
                }
            } catch (error) {
                console.error('Nao foi possivel salvar o recorde.', error);
            }
        }

        boardWrap.addEventListener('click', () => {
            if (isGameOver) {
                startGame();
                return;
            }

            if (isPaused) {
                togglePause();
                return;
            }

            if (!isRunning) {
                startGame();
            }
        });

        window.addEventListener('keydown', (event) => {
            const key = event.key.toLowerCase();

            if (event.key === 'ArrowUp' || key === 'w') {
                event.preventDefault();
                setDirection({ x: 0, y: -1 });
            } else if (event.key === 'ArrowDown' || key === 's') {
                event.preventDefault();
                setDirection({ x: 0, y: 1 });
            } else if (event.key === 'ArrowLeft' || key === 'a') {
                event.preventDefault();
                setDirection({ x: -1, y: 0 });
            } else if (event.key === 'ArrowRight' || key === 'd') {
                event.preventDefault();
                setDirection({ x: 1, y: 0 });
            } else if (event.key === ' ') {
                event.preventDefault();
                togglePause();
            }
        });

        document.querySelectorAll('[data-direction]').forEach((button) => {
            button.addEventListener('click', () => {
                const directions = {
                    up: { x: 0, y: -1 },
                    down: { x: 0, y: 1 },
                    left: { x: -1, y: 0 },
                    right: { x: 1, y: 0 },
                };

                setDirection(directions[button.dataset.direction]);
            });
        });

        resetGame();
    </script>
</body>
</html>
