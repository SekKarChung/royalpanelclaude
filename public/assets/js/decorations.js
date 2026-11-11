(function() {
    if (!window.RoyalDecorations) return;
    
    // strict check for active state
    const isActive = window.RoyalDecorations.is_active == 1 || window.RoyalDecorations.is_active === 'true';
    if (!isActive) return;

    const settings = window.RoyalDecorations;

    // Snow
    if (settings.snow_fall === 'true') {
        initSnow(settings);
    }

    // Fireworks
    if (settings.fire_works === 'true') {
        initFireworks(settings);
    }

    // Confetti
    if (settings.confetti === 'true') {
        initConfetti(settings);
    }

    // Garlands (Lights)
    if (settings.garlands === 'true') {
        initLights(settings);
    }

    // Balloons
    if (settings.balloons === 'true') {
        initBalloons(settings);
    }

    // Cursor Trail
    if (settings.cursor_trail === 'true') {
        initCursorTrail(settings);
    }

    // Toys
    if (settings.toys === 'true') {
        initToys(settings);
    }

    // Music - Removed as per request
    /*
    if (settings.music_file && settings.music_file !== '') {
        initMusic(settings);
    }
    */

    function initSnow(config) {
        const canvas = document.createElement('canvas');
        canvas.style.position = 'fixed';
        canvas.style.top = '0';
        canvas.style.left = '0';
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        canvas.style.pointerEvents = 'none';
        canvas.style.zIndex = '9999';
        canvas.id = 'royal-snow-canvas';
        document.body.appendChild(canvas);

        const ctx = canvas.getContext('2d');
        let width = window.innerWidth;
        let height = window.innerHeight;
        canvas.width = width;
        canvas.height = height;

        const particles = [];
        const count = parseInt(config.snowflakes) || 50;
        const speedBase = parseInt(config.snow_speed) || 5;

        for (let i = 0; i < count; i++) {
            particles.push({
                x: Math.random() * width,
                y: Math.random() * height,
                r: Math.random() * 4 + 1,
                d: Math.random() * count,
                speed: Math.random() * speedBase + 1
            });
        }

        function draw() {
            ctx.clearRect(0, 0, width, height);
            ctx.fillStyle = "rgba(255, 255, 255, 0.8)";
            ctx.beginPath();
            for (let i = 0; i < count; i++) {
                let p = particles[i];
                ctx.moveTo(p.x, p.y);
                ctx.arc(p.x, p.y, p.r, 0, Math.PI * 2, true);
            }
            ctx.fill();
            update();
        }

        let angle = 0;
        function update() {
            angle += 0.01;
            for (let i = 0; i < count; i++) {
                let p = particles[i];
                p.y += Math.cos(angle + p.d) + 1 + p.r / 2; 
                p.x += Math.sin(angle) * 2;

                if (p.x > width + 5 || p.x < -5 || p.y > height) {
                    if (i % 3 > 0) {
                        particles[i] = { x: Math.random() * width, y: -10, r: p.r, d: p.d, speed: p.speed };
                    } else {
                        if (Math.sin(angle) > 0) {
                            particles[i] = { x: -5, y: Math.random() * height, r: p.r, d: p.d, speed: p.speed };
                        } else {
                            particles[i] = { x: width + 5, y: Math.random() * height, r: p.r, d: p.d, speed: p.speed };
                        }
                    }
                }
            }
        }
        
        window.addEventListener('resize', function() {
            width = window.innerWidth;
            height = window.innerHeight;
            canvas.width = width;
            canvas.height = height;
        });

        setInterval(draw, 33);
    }
    
    function initFireworks(config) {
        // Basic particle system for fireworks
        const canvas = document.createElement('canvas');
        canvas.style.position = 'fixed';
        canvas.style.top = '0';
        canvas.style.left = '0';
        canvas.style.width = '100%';
        canvas.style.height = '100%';
        canvas.style.pointerEvents = 'none';
        canvas.style.zIndex = '9998';
        document.body.appendChild(canvas);
        
        const ctx = canvas.getContext('2d');
        let w = window.innerWidth;
        let h = window.innerHeight;
        canvas.width = w;
        canvas.height = h;

        const particles = [];
        const rockets = [];
        const MAX_PARTICLES = 400;

        class Particle {
            constructor(x, y, color) {
                this.x = x;
                this.y = y;
                this.color = color;
                const angle = Math.random() * Math.PI * 2;
                const speed = Math.random() * 3 + 1;
                this.vx = Math.cos(angle) * speed;
                this.vy = Math.sin(angle) * speed;
                this.alpha = 1;
                this.decay = Math.random() * 0.015 + 0.015;
            }
            draw() {
                ctx.globalAlpha = this.alpha;
                ctx.fillStyle = this.color;
                ctx.beginPath();
                ctx.arc(this.x, this.y, 2, 0, Math.PI * 2);
                ctx.fill();
            }
            update() {
                this.x += this.vx;
                this.y += this.vy;
                this.vy += 0.05; // gravity
                this.alpha -= this.decay;
            }
        }

        function launchRocket() {
            const x = Math.random() * w;
            // Simple immediate explosion for this lightweight version
            createExplosion(x, h * (0.2 + Math.random() * 0.5)); 
        }

        function createExplosion(x, y) {
            const color = `hsl(${Math.random() * 360}, 50%, 50%)`;
            for (let i = 0; i < 50; i++) {
                particles.push(new Particle(x, y, color));
            }
        }

        function loop() {
            ctx.globalAlpha = 0.1;
            ctx.fillStyle = 'rgba(0, 0, 0, 0)'; // Transparent clear to leave trails if we wanted, but clear fully for performance
            ctx.clearRect(0, 0, w, h);
            
            for (let i = particles.length - 1; i >= 0; i--) {
                const p = particles[i];
                p.update();
                p.draw();
                if (p.alpha <= 0) particles.splice(i, 1);
            }

            requestAnimationFrame(loop);
        }
        loop();

        // Fire based on speed setting
        let interval = 2000;
        if(config.fire_speed === 'fast') interval = 800;
        if(config.fire_speed === 'medium') interval = 1500;
        
        setInterval(launchRocket, interval);
    }

    function initConfetti(config) {
        const colors = ['#d13447', '#ffbf00', '#263672', '#7b2cbf', '#ffffff'];
        const container = document.createElement('div');
        container.style.position = 'fixed';
        container.style.top = '0';
        container.style.left = '0';
        container.style.width = '100%';
        container.style.height = '100%';
        container.style.pointerEvents = 'none';
        container.style.zIndex = '9996';
        container.style.overflow = 'hidden';
        document.body.appendChild(container);

        for(let i = 0; i < 75; i++) {
            const el = document.createElement('div');
            el.style.position = 'absolute';
            el.style.width = Math.random() * 10 + 5 + 'px';
            el.style.height = Math.random() * 5 + 5 + 'px';
            el.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
            el.style.left = Math.random() * 100 + 'vw';
            el.style.top = -20 + 'px';
            el.style.transform = `rotate(${Math.random() * 360}deg)`;
            el.style.opacity = Math.random();
            
            // Animate
            const duration = Math.random() * 3 + 3;
            const delay = Math.random() * 5;
            
            el.style.transition = `top ${duration}s ease-in, transform ${duration}s linear, opacity ${duration}s ease-in`;
            el.style.transitionDelay = `${delay}s`;
            
            container.appendChild(el);
            
            // Trigger animation
            setTimeout(() => {
                 el.style.top = '110vh';
                 el.style.transform = `rotate(${Math.random() * 720}deg) translateX(${Math.random()*100-50}px)`;
                 el.style.opacity = 0;
            }, 100);
            
            // Reset loop
            el.addEventListener('transitionend', () => {
                el.style.transition = 'none';
                el.style.top = -20 + 'px';
                el.style.opacity = Math.random();
                setTimeout(() => {
                    el.style.transition = `top ${duration}s ease-in, transform ${duration}s linear, opacity ${duration}s ease-in`;
                    el.style.top = '110vh';
                    el.style.transform = `rotate(${Math.random() * 720}deg) translateX(${Math.random()*100-50}px)`;
                    el.style.opacity = 0;
                }, 100);
            });
        }
    }

    function initMusic(config) {
        // Ensure path is absolute or correctly relative
        let musicPath = config.music_file;
        if (musicPath && !musicPath.startsWith('http') && !musicPath.startsWith('/')) {
            musicPath = '/' + musicPath;
        }
        
        console.log("Decorations: initializing music from", musicPath);
        const audio = new Audio(musicPath);
        audio.volume = (parseInt(config.music_volume) || 50) / 100;
        audio.loop = true;
        
        const playPromise = audio.play();
        if (playPromise !== undefined) {
            playPromise.catch(error => {
                console.log("Auto-play prevented. Waiting for interaction.");
                document.addEventListener('click', () => {
                    audio.play().catch(e => console.error("Audio play failed on click:", e));
                }, { once: true });
            });
        }
    }

    function initLights(config) {
        const container = document.createElement('ul');
        container.className = 'royal-lights';
        // Style dynamically injected
        const style = document.createElement('style');
        
        let colors = ['#263672', '#d13447', '#ffbf00', '#7b2cbf']; // Default
        if (config.gar_style === 'warm') colors = ['#f8b500', '#fcf6ba', '#ffe6a7', '#f8b500'];
        if (config.gar_style === 'cool') colors = ['#00ffff', '#007bff', '#48cae4', '#caf0f8'];
        
        // Generate CSS for the lights
        let css = `
            .royal-lights {
                text-align: center;
                white-space: nowrap;
                overflow: hidden;
                position: absolute;
                z-index: 9995;
                margin: -15px 0 0 0;
                padding: 0;
                pointer-events: none;
                width: 100%;
                top: 0;
                left: 0;
            }
            .royal-lights li {
                position: relative;
                animation-fill-mode: both;
                animation-iteration-count: infinite;
                list-style: none;
                margin: 0;
                padding: 0;
                display: block;
                width: 12px;
                height: 28px;
                border-radius: 50%;
                margin: 20px;
                display: inline-block;
                background: ${colors[0]};
                box-shadow: 0px 4.66667px 24px 3px ${colors[0]};
                animation-name: flash-1;
                animation-duration: 2s;
            }
            .royal-lights li:nth-child(2n+1) {
                background: ${colors[1]};
                box-shadow: 0px 4.66667px 24px 3px ${colors[1]};
                animation-name: flash-2;
                animation-duration: 0.4s;
            }
            .royal-lights li:nth-child(4n+2) {
                background: ${colors[2]};
                box-shadow: 0px 4.66667px 24px 3px ${colors[2]};
                animation-name: flash-3;
                animation-duration: 1.1s;
            }
            .royal-lights li:before {
                content: "";
                position: absolute;
                background: #222;
                width: 10px;
                height: 9.33333px;
                border-radius: 3px;
                top: -4.66667px;
                left: 1px;
            }
            .royal-lights li:after {
                content: "";
                top: -14px;
                left: 9px;
                position: absolute;
                width: 52px;
                height: 18.66667px;
                border-bottom: solid #222 2px;
                border-radius: 50%;
            }
            @keyframes flash-1 {
                0%, 100% { background: ${colors[0]}; box-shadow: 0px 4.66667px 24px 3px ${colors[0]}; }
                50% { background: rgba(38, 54, 114, 0.4); box-shadow: 0px 4.66667px 24px 3px rgba(38, 54, 114, 0.2); }
            }
            @keyframes flash-2 {
                0%, 100% { background: ${colors[1]}; box-shadow: 0px 4.66667px 24px 3px ${colors[1]}; }
                50% { background: rgba(209, 52, 71, 0.4); box-shadow: 0px 4.66667px 24px 3px rgba(209, 52, 71, 0.2); }
            }
            @keyframes flash-3 {
                0%, 100% { background: ${colors[2]}; box-shadow: 0px 4.66667px 24px 3px ${colors[2]}; }
                50% { background: rgba(255, 191, 0, 0.4); box-shadow: 0px 4.66667px 24px 3px rgba(255, 191, 0, 0.2); }
            }
        `;
        
        style.innerHTML = css;
        document.head.appendChild(style);
        
        // Add bulbs
        const bulbsCount = Math.floor(window.innerWidth / 40); // Dynamic count
        for(let i=0; i<bulbsCount; i++) {
            container.appendChild(document.createElement('li'));
        }
        
        document.body.appendChild(container);
    }

    function initToys(config) {
        const activeToys = [];
        const toysList = ['a','b','c','d','e','f','g','h','i','j','k','l'];
        
        // High quality 3D-style emojis
        const icons = {
            'a': '🎁', 'b': '🎅', 'c': '🎄', 
            'd': '⛄', 'e': '🌟', 'f': '🔔',
            'g': '🧦', 'h': '🦌', 'i': '🍬',
            'j': '🔮', 'k': '🎀', 'l': '🍪'
        };

        toysList.forEach(t => {
            if (config['toy_' + t] == 1) {
                activeToys.push(icons[t]);
            }
        });

        if (activeToys.length === 0) return;

        const container = document.createElement('div');
        container.style.position = 'fixed';
        container.style.top = '0';
        container.style.left = '0';
        container.style.width = '100%';
        container.style.height = '100%';
        container.style.pointerEvents = 'none';
        container.style.zIndex = '9997';
        container.style.overflow = 'hidden';
        document.body.appendChild(container);

        const count = parseInt(config.toy_quantity) || 20;
        const speed = parseInt(config.toy_speed) || 3;
        const sizeBase = parseInt(config.toy_size) || 50;

        for (let i = 0; i < count; i++) {
            const iconChar = activeToys[Math.floor(Math.random() * activeToys.length)];
            const el = document.createElement('div');
            el.textContent = iconChar;
            el.style.position = 'absolute';
            el.style.fontSize = sizeBase + 'px';
            el.style.left = Math.random() * 100 + 'vw';
            el.style.top = '-100px';
            // Add 3D-like depth with shadows and filters
            el.style.textShadow = '2px 2px 5px rgba(0,0,0,0.3)'; 
            el.style.filter = 'drop-shadow(0 5px 5px rgba(0,0,0,0.2))';
            el.style.cursor = 'default';
            el.style.userSelect = 'none';
            
            const duration = (Math.random() * 5 + 10) / (speed/3);
            const delay = Math.random() * 10;
            
            el.style.transition = `top ${duration}s linear, transform ${duration}s ease-in-out`;
            
            container.appendChild(el);

            // Initial launch
            setTimeout(() => {
                el.style.top = '110vh';
                el.style.transform = `rotate(${Math.random() * 180 - 90}deg) scale(${Math.random() * 0.4 + 0.8})`;
            }, delay * 100);

            // Loop
            el.addEventListener('transitionend', () => {
                if (config.toy_launch === 'infinite') {
                    el.style.transition = 'none';
                    el.style.top = '-100px';
                    el.style.left = Math.random() * 95 + 'vw'; // Keep within bounds
                    
                    // Force reflow
                    void el.offsetWidth;
                    
                    el.style.transition = `top ${duration}s linear, transform ${duration}s ease-in-out`;
                    el.style.top = '110vh';
                    el.style.transform = `rotate(${Math.random() * 180 - 90}deg) scale(${Math.random() * 0.4 + 0.8})`;
                }
            });
        }
    }

    function initBalloons(config) {
        const colors = ['#e74c3c', '#3498db', '#f1c40f', '#2ecc71', '#9b59b6', '#e67e22'];
        const container = document.createElement('div');
        container.style.position = 'fixed';
        container.style.top = '0';
        container.style.left = '0';
        container.style.width = '100%';
        container.style.height = '100%';
        container.style.pointerEvents = 'none';
        container.style.zIndex = '9994';
        container.style.overflow = 'hidden';
        document.body.appendChild(container);

        // Add balloon style
        const style = document.createElement('style');
        style.innerHTML = `
            .royal-balloon {
                position: absolute;
                width: 30px;
                height: 40px;
                border-radius: 50% 50% 50% 50% / 40% 40% 60% 60%;
                box-shadow: inset -5px -5px 0 rgba(0,0,0,0.1);
            }
            .royal-balloon:before {
                content: "";
                position: absolute;
                bottom: -8px;
                left: 50%;
                transform: translateX(-50%);
                width: 0;
                height: 0;
                border-left: 5px solid transparent;
                border-right: 5px solid transparent;
                border-top: 8px solid currentColor;
            }
            .royal-balloon:after {
                content: "";
                position: absolute;
                bottom: -20px;
                left: 50%;
                width: 1px;
                height: 20px;
                background: rgba(0,0,0,0.2);
            }
        `;
        document.head.appendChild(style);

        const count = 15; // Not too crowded
        for(let i=0; i<count; i++) {
            const el = document.createElement('div');
            el.className = 'royal-balloon';
            const color = colors[Math.floor(Math.random() * colors.length)];
            el.style.backgroundColor = color;
            el.style.color = color; // For the pseudo-element border
            
            el.style.left = Math.random() * 100 + 'vw';
            el.style.bottom = '-100px';
            
            // Randomize size
            const scale = Math.random() * 0.5 + 0.8;
            el.style.transform = `scale(${scale})`;
            el.style.opacity = 0.9;

            const duration = Math.random() * 10 + 15; // Slow rise
            el.style.transition = `bottom ${duration}s linear, margin-left 3s ease-in-out infinite alternative`;
            
            // Add sway
            el.style.marginLeft = '0px';
            
            container.appendChild(el);

            // Loop
            function fly() {
                el.style.transition = 'none';
                el.style.bottom = '-100px';
                el.style.left = Math.random() * 100 + 'vw';
                
                setTimeout(() => {
                    el.style.transition = `bottom ${duration}s linear`;
                    el.style.bottom = '110vh';
                }, 100);
            }
            
            setTimeout(fly, Math.random() * 10000);
            el.addEventListener('transitionend', fly);
        }
    }

    function initCursorTrail(config) {
        // Simple sparkle trail
        const colors = ['#FFD700', '#FF69B4', '#00BFFF', '#ffffff'];
        let particles = [];
        
        document.addEventListener('mousemove', function(e) {
            createSparkle(e.clientX, e.clientY);
        });

        function createSparkle(x, y) {
            const el = document.createElement('div');
            el.style.position = 'fixed';
            el.style.left = x + 'px';
            el.style.top = y + 'px';
            el.style.width = '6px';
            el.style.height = '6px';
            el.style.backgroundColor = colors[Math.floor(Math.random() * colors.length)];
            el.style.borderRadius = '50%';
            el.style.pointerEvents = 'none';
            el.style.zIndex = '10000';
            el.style.transform = 'translate(-50%, -50%)';
            el.style.transition = 'all 0.8s ease-out';
            
            document.body.appendChild(el);
            
            // Explode outward slightly
            requestAnimationFrame(() => {
                const destX = (Math.random() - 0.5) * 50;
                const destY = (Math.random() - 0.5) * 50;
                el.style.transform = `translate(${destX}px, ${destY}px) scale(0)`;
                el.style.opacity = 0;
            });

            setTimeout(() => {
                el.remove();
            }, 800);
        }
    }

    function getRandomColor() {
        const colors = ['#ff0000', '#00ff00', '#0000ff', '#ffff00', '#ff00ff', '#00ffff', '#ffffff'];
        return colors[Math.floor(Math.random() * colors.length)];
    }

})();
