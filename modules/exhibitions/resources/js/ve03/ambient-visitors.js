import * as THREE from 'three';
import { clone as cloneSkeleton } from 'three/addons/utils/SkeletonUtils.js';
import { disposeObjectTree } from './resource-disposer.js';
import { connectVisitorRoutes } from './visitor-routes.js';
import { SeatedPose } from './seated-pose.js';

const TAU = Math.PI * 2;
const clamp = (value, minimum, maximum) => Math.min(maximum, Math.max(minimum, value));
const wrap = (angle) => Math.atan2(Math.sin(angle), Math.cos(angle));
const lerp = (a, b, t) => a + (b - a) * t;

const SKIN_TONES = [0xf1c9a5, 0xe3b28c, 0xcf9a72, 0xb07a52, 0x8a5a3a, 0x6b4229];
const HAIR_TONES = [0x151210, 0x2b2019, 0x4a3524, 0x6d5236, 0x9c8560, 0x8c8c8c];
const EYE_TONES = [0x2a1d14, 0x3b2a1a, 0x243447, 0x4a3b26];

const PALETTES = [
    { coat: 0x26324a, shirt: 0xe9e3d7, trousers: 0x1b2230, shoes: 0x15110f }, // navy suit
    { coat: 0x2f2c29, shirt: 0xd9d0c1, trousers: 0x232120, shoes: 0x191512 }, // charcoal suit
    { coat: 0x6d4d3a, shirt: 0xefe6d6, trousers: 0x3b302a, shoes: 0x2a1f18 }, // camel
    { coat: 0x5c1f27, shirt: 0xe8ddd0, trousers: 0x2a2320, shoes: 0x1d1512 }, // burgundy
    { coat: 0x3c4a3a, shirt: 0xe4e0d4, trousers: 0x2a2b26, shoes: 0x191a16 }, // forest
    { coat: 0x7a7469, shirt: 0xf0ece2, trousers: 0x3a3733, shoes: 0x24211d }, // stone
    { coat: 0x1f3b45, shirt: 0xe6e9e4, trousers: 0x1c2a2e, shoes: 0x141b1d }, // teal
    { coat: 0x8a5f63, shirt: 0xf1e7de, trousers: 0x3a2b2c, shoes: 0x261a1a }, // rosewood
];

const DRESS_TONES = [0x4b2230, 0x2f3a4c, 0x5a4a36, 0x3b4a3f, 0x6a5560, 0x2a2a2a];

function makeRng(seed) {
    let value = seed >>> 0;
    return () => {
        value = (value + 0x6d2b79f5) >>> 0;
        let t = value;
        t = Math.imul(t ^ (t >>> 15), t | 1);
        t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
        return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
    };
}

function cacheKey(...parts) {
    return parts.join(':');
}

/**
 * Shared geometry and material caches keep six visitors at roughly the same
 * memory footprint as a single one.
 */
class VisitorAssets {
    constructor() {
        this.geometries = new Map();
        this.materials = new Map();
    }

    capsule(radius, length) {
        const key = cacheKey('capsule', radius.toFixed(3), length.toFixed(3));
        if (!this.geometries.has(key)) {
            this.geometries.set(key, new THREE.CapsuleGeometry(radius, length, 4, 10));
        }
        return this.geometries.get(key);
    }

    sphere(radius, widthSegments = 14, heightSegments = 10) {
        const key = cacheKey('sphere', radius.toFixed(3), widthSegments, heightSegments);
        if (!this.geometries.has(key)) {
            this.geometries.set(key, new THREE.SphereGeometry(radius, widthSegments, heightSegments));
        }
        return this.geometries.get(key);
    }

    cone(radius, height, segments = 10) {
        const key = cacheKey('cone', radius.toFixed(3), height.toFixed(3), segments);
        if (!this.geometries.has(key)) {
            this.geometries.set(key, new THREE.ConeGeometry(radius, height, segments));
        }
        return this.geometries.get(key);
    }

    box(width, height, depth) {
        const key = cacheKey('box', width.toFixed(3), height.toFixed(3), depth.toFixed(3));
        if (!this.geometries.has(key)) {
            this.geometries.set(key, new THREE.BoxGeometry(width, height, depth));
        }
        return this.geometries.get(key);
    }

    skirt(topRadius, bottomRadius, height) {
        const key = cacheKey('skirt', topRadius.toFixed(3), bottomRadius.toFixed(3), height.toFixed(3));
        if (!this.geometries.has(key)) {
            this.geometries.set(key, new THREE.CylinderGeometry(topRadius, bottomRadius, height, 16, 1, true));
        }
        return this.geometries.get(key);
    }

    hairCap(radius) {
        const key = cacheKey('haircap', radius.toFixed(3));
        if (!this.geometries.has(key)) {
            this.geometries.set(key, new THREE.SphereGeometry(radius, 16, 12, 0, TAU, 0, Math.PI * 0.58));
        }
        return this.geometries.get(key);
    }

    material(color, { roughness = 0.82, metalness = 0, sheen = false } = {}) {
        const key = cacheKey('mat', color, roughness.toFixed(2), metalness.toFixed(2), sheen ? 1 : 0);
        if (!this.materials.has(key)) {
            this.materials.set(key, new THREE.MeshStandardMaterial({
                color,
                roughness,
                metalness,
                side: sheen ? THREE.DoubleSide : THREE.FrontSide,
            }));
        }
        return this.materials.get(key);
    }

    dispose() {
        for (const geometry of this.geometries.values()) geometry.dispose();
        for (const material of this.materials.values()) material.dispose();
        this.geometries.clear();
        this.materials.clear();
    }
}

function mesh(geometry, material, parent, position = [0, 0, 0], rotation = null) {
    const object = new THREE.Mesh(geometry, material);
    object.position.set(position[0], position[1], position[2]);
    if (rotation) object.rotation.set(rotation[0], rotation[1], rotation[2]);
    // Visitors must never intercept the artwork ray or the placement cursor.
    object.raycast = () => {};
    object.userData.ve03AmbientVisitor = true;
    parent.add(object);
    return object;
}

function buildVisitor(assets, rng, index) {
    const root = new THREE.Group();
    root.name = `VE03_VISITOR_${index + 1}`;
    root.raycast = () => {};

    const heightScale = 0.965 + rng() * 0.07;
    const build = 0.92 + rng() * 0.16;
    const feminine = rng() < 0.48;
    const skin = assets.material(SKIN_TONES[Math.floor(rng() * SKIN_TONES.length)], { roughness: 0.66 });
    const hairColor = HAIR_TONES[Math.floor(rng() * HAIR_TONES.length)];
    const hair = assets.material(hairColor, { roughness: 0.9 });
    const eye = assets.material(EYE_TONES[Math.floor(rng() * EYE_TONES.length)], { roughness: 0.4 });
    const palette = PALETTES[Math.floor(rng() * PALETTES.length)];
    const coat = assets.material(feminine ? DRESS_TONES[Math.floor(rng() * DRESS_TONES.length)] : palette.coat, { roughness: 0.88 });
    const shirt = assets.material(palette.shirt, { roughness: 0.86 });
    const lower = assets.material(palette.trousers, { roughness: 0.9 });
    const shoes = assets.material(palette.shoes, { roughness: 0.38, metalness: 0.06 });
    const lips = assets.material(0xa86a5c, { roughness: 0.7 });

    root.scale.setScalar(heightScale);

    // ---- pelvis and legs -------------------------------------------------
    const hips = new THREE.Group();
    hips.position.y = 0.92;
    root.add(hips);

    const pelvis = mesh(assets.capsule(0.115, 0.1), feminine ? coat : lower, hips, [0, 0.02, 0]);
    pelvis.scale.set(1.45 * build, 1, 1.0);

    const legs = [];
    for (const side of [-1, 1]) {
        const hipPivot = new THREE.Group();
        hipPivot.position.set(side * 0.085 * build, 0, 0);
        hips.add(hipPivot);

        const thigh = mesh(assets.capsule(0.068, 0.3), feminine ? lower : lower, hipPivot, [0, -0.2, 0]);
        thigh.scale.set(1.0, 1, 1.0);

        const knee = new THREE.Group();
        knee.position.set(0, -0.42, 0);
        hipPivot.add(knee);

        const shin = mesh(assets.capsule(0.055, 0.3), feminine ? skin : lower, knee, [0, -0.2, 0]);
        if (feminine) shin.scale.set(1, 1, 1);

        const foot = mesh(assets.box(0.095, 0.075, 0.235), shoes, knee, [0, -0.405, 0.05]);

        legs.push({ hipPivot, knee, side, thigh, shin, foot });
        if (feminine) {
            // The skirt hides the thigh; keep it in the graph for the walk cycle
            // but make it invisible so the hem stays clean.
            thigh.visible = false;
        }
    }

    if (feminine) {
        const skirt = mesh(assets.skirt(0.155 * build, 0.285 * build, 0.42), coat, hips, [0, -0.19, 0]);
        skirt.material.side = THREE.DoubleSide;
    }

    // ---- torso -----------------------------------------------------------
    const torso = new THREE.Group();
    torso.position.y = 0.07;
    hips.add(torso);

    const chest = mesh(assets.capsule(0.15, 0.26), coat, torso, [0, 0.23, 0]);
    chest.scale.set(1.28 * build, 1, 0.76);

    // A sliver of shirt and, for suits, a quiet lapel line.
    if (!feminine) {
        const shirtFront = mesh(assets.box(0.1, 0.26, 0.02), shirt, torso, [0, 0.27, 0.115]);
        shirtFront.scale.set(1, 1, 1);
        for (const side of [-1, 1]) {
            mesh(assets.box(0.02, 0.28, 0.015), coat, torso, [side * 0.075, 0.27, 0.118], [0, 0, side * 0.16]);
        }
    }

    const shoulders = new THREE.Group();
    shoulders.position.y = 0.44;
    torso.add(shoulders);

    // ---- arms ------------------------------------------------------------
    const arms = [];
    for (const side of [-1, 1]) {
        const shoulder = new THREE.Group();
        shoulder.position.set(side * 0.2 * build, 0.01, 0);
        shoulder.rotation.z = side * 0.06;
        shoulders.add(shoulder);

        const upper = mesh(assets.capsule(0.048, 0.2), coat, shoulder, [0, -0.135, 0]);
        const elbow = new THREE.Group();
        elbow.position.set(0, -0.27, 0);
        shoulder.add(elbow);
        const forearm = mesh(assets.capsule(0.04, 0.18), feminine ? skin : coat, elbow, [0, -0.12, 0]);
        const hand = mesh(assets.sphere(0.043), skin, elbow, [0, -0.25, 0.005]);

        arms.push({ shoulder, elbow, upper, forearm, hand, side });
    }

    // ---- neck and head ---------------------------------------------------
    const neck = mesh(assets.capsule(0.042, 0.04), skin, torso, [0, 0.47, 0]);

    const headPivot = new THREE.Group();
    headPivot.position.set(0, 0.55, 0);
    torso.add(headPivot);

    const head = mesh(assets.sphere(0.095, 18, 14), skin, headPivot, [0, 0.075, 0]);
    head.scale.set(0.94, 1.1, 1.0);

    // face
    for (const side of [-1, 1]) {
        mesh(assets.sphere(0.0105, 8, 6), eye, headPivot, [side * 0.033, 0.088, 0.086]);
        mesh(assets.sphere(0.017, 8, 6), skin, headPivot, [side * 0.093, 0.075, 0.0]);
        mesh(assets.box(0.032, 0.006, 0.008), hair, headPivot, [side * 0.034, 0.112, 0.088], [0, 0, side * -0.08]);
    }
    mesh(assets.cone(0.013, 0.03, 8), skin, headPivot, [0, 0.062, 0.096], [Math.PI / 2, 0, 0]);
    mesh(assets.box(0.03, 0.006, 0.006), lips, headPivot, [0, 0.028, 0.091]);

    // hair
    const hairCap = mesh(assets.hairCap(0.099), hair, headPivot, [0, 0.085, -0.002]);
    hairCap.scale.set(0.98, 1.05, 1.02);
    const style = rng();
    if (style < 0.32) {
        // bun
        mesh(assets.sphere(0.045), hair, headPivot, [0, 0.075, -0.085]);
    } else if (style < 0.6) {
        // shoulder-length
        const back = mesh(assets.capsule(0.06, 0.14), hair, headPivot, [0, -0.03, -0.055]);
        back.scale.set(1.15, 1, 0.7);
    } else if (style < 0.78) {
        // short crop with a little volume
        const top = mesh(assets.sphere(0.075), hair, headPivot, [0, 0.115, -0.012]);
        top.scale.set(1.0, 0.7, 1.0);
    }

    root.traverse((object) => {
        if (object.isMesh) object.castShadow = false;
    });

    return {
        root,
        hips,
        torso,
        headPivot,
        legs,
        arms,
        heightScale,
        feminine,
    };
}

class Visitor {
    constructor(rig, route, rng, index, fraction) {
        this.rig = rig;
        this.route = route.points;
        this.loop = route.loop;
        this.rng = rng;
        this.index = index;
        this.position = new THREE.Vector3();
        this.yaw = 0;
        this.phase = rng() * TAU;
        this.speed = 0.79 + rng() * 0.28;
        this.moveSpeed = 0;
        this.turnSpeed = 0;
        this.seat = null;
        this.seatCooldown = 0;
        this.direction = 1;
        this.state = 'walk';
        this.timer = 0;
        this.gaze = null;
        this.headYaw = 0;
        this.headPitch = 0;
        this.bodyTargetYaw = 0;
        this.idleSeed = rng() * 10;
        this.bobOffset = rng() * 10;
        this.startDelay = rng() * 1.6;
        this.pausedByPlayer = 0;

        const lengths = this.route.slice(0, this.loop ? this.route.length : -1).map((point, index) => {
            const next = this.route[(index + 1) % this.route.length];
            return Math.hypot(next.x - point.x, next.z - point.z);
        });
        let distance = fraction * lengths.reduce((total, length) => total + length, 0);
        let segment = 0;
        while (segment < lengths.length - 1 && distance >= lengths[segment]) distance -= lengths[segment++];
        const start = this.route[segment];
        this.waypoint = (segment + 1) % this.route.length;
        const end = this.route[this.waypoint];
        const progress = lengths[segment] > 0 ? distance / lengths[segment] : 0;
        this.position.set(lerp(start.x, end.x, progress), lerp(start.y, end.y, progress), lerp(start.z, end.z, progress));
        this.yaw = Math.atan2(end.x - start.x, end.z - start.z);
        this.apply();
    }

    attachAvatar(model) {
        const character = cloneSkeleton(model.scene);
        const root = new THREE.Group();
        root.add(character);
        const scale = 0.96 + (this.index % 3) * 0.035;
        character.scale.multiplyScalar(scale);
        character.position.y -= model.floor * scale;

        // Each visitor gets its own material instances so a quiet tint shift
        // keeps six figures from looking like six copies of the same person.
        const tint = 0.88 + ((this.index * 37) % 100) / 100 * 0.18;
        character.traverse((object) => {
            if (!object.isMesh) return;
            object.raycast = () => {};
            object.castShadow = false;
            if (object.isSkinnedMesh) object.frustumCulled = false;
            if (object.material) {
                const material = object.material.clone();
                if (material.color) material.color.multiplyScalar(tint);
                object.material = material;
            }
        });

        const parent = this.rig.root.parent;
        if (parent) parent.remove(this.rig.root);
        const mixer = new THREE.AnimationMixer(character);
        const idle = mixer.clipAction(model.idle).play();
        const walk = mixer.clipAction(model.walk).play();
        idle.time = this.rng() * model.idle.duration;
        walk.time = this.rng() * model.walk.duration;
        walk.setEffectiveWeight(0);
        mixer.update(0);

        this.rig = {
            kind: 'glb',
            root,
            mixer,
            idle,
            walk,
            sit: model.sit ? mixer.clipAction(model.sit) : null,
            seatedPose: model.sit ? new SeatedPose(character) : null,
            // In the relaxed clip the planted foot travels 1.30 m/s in model space.
            strideSpeed: 1.30 * scale,
            walkWeight: 0,
        };
        parent?.add(root);
        this.apply();
    }

    update(dt, playerPosition, others) {
        this.seatCooldown = Math.max(0, this.seatCooldown - dt);
        if (this.seat) {
            this.updateSeat(dt);
            return;
        }
        this.turnSpeed = 0;
        if (this.startDelay > 0) {
            this.startDelay -= dt;
            this.animate(dt, 0);
            return;
        }

        const distanceToPlayer = playerPosition && Math.abs(playerPosition.y - this.position.y - 1.6) < 1
            ? Math.hypot(this.position.x - playerPosition.x, this.position.z - playerPosition.z)
            : Infinity;
        const blockedByPlayer = distanceToPlayer < 0.85 && (
            (playerPosition.x - this.position.x) * Math.sin(this.yaw)
                + (playerPosition.z - this.position.z) * Math.cos(this.yaw) > 0
        );
        this.pausedByPlayer = blockedByPlayer ? 1 : Math.max(0, this.pausedByPlayer - dt * 2);

        if (this.state === 'view') {
            this.timer -= dt;
            this.face(this.bodyTargetYaw, dt, 1.8);
            this.animate(dt, 0);
            this.lookAt(this.gaze, dt);
            this.apply();
            if (this.timer <= 0) {
                this.state = 'walk';
                this.gaze = null;
                this.advance();
            }
            return;
        }

        const target = this.route[this.waypoint];
        const dx = target.x - this.position.x;
        const dz = target.z - this.position.z;
        const distance = Math.hypot(dx, dz);
        const next = this.route[this.nextWaypoint()];
        const desired = Math.atan2(dx, dz);
        const corner = Math.abs(wrap(Math.atan2(next.x - target.x, next.z - target.z) - desired));
        const canView = Array.isArray(target.gaze) && target.gaze.length === 3 && target.gaze.every(Number.isFinite);
        const canSit = target.seat && !target.seat.occupant && this.rig.sit && this.seatCooldown === 0 && !blockedByPlayer;
        const mustSlow = canView || canSit || corner > 0.52;

        if (distance <= Math.max(0.007, this.moveSpeed * dt)) {
            this.position.set(target.x, target.y, target.z);
            if (canSit) {
                this.seat = target.seat;
                this.seat.occupant = this;
                this.seatStage = 'turn';
                this.moveSpeed = 0;
            } else if (canView && this.rng() < 0.48 && this.pausedByPlayer === 0) {
                this.state = 'view';
                this.moveSpeed = 0;
                this.timer = 3 + this.rng() * 4;
                this.gaze = target.gaze;
                this.bodyTargetYaw = Math.atan2(target.gaze[0] - this.position.x, target.gaze[2] - this.position.z);
            } else {
                this.advance();
            }
            this.animate(dt, this.moveSpeed);
            this.apply();
            return;
        }

        this.face(desired, dt, 2.25);
        const alignment = clamp((Math.cos(wrap(desired - this.yaw)) - 0.86) / 0.14, 0, 1);
        let targetSpeed = this.speed * alignment;
        if (mustSlow) targetSpeed = Math.min(targetSpeed, Math.max(0.14, Math.sqrt(distance * 2 * 0.85)));
        if (distanceToPlayer < 1.5) targetSpeed *= blockedByPlayer ? 0 : 0.65;
        for (const other of others) {
            if (other === this || Math.abs(other.position.y - this.position.y) > 0.8) continue;
            const ox = other.position.x - this.position.x;
            const oz = other.position.z - this.position.z;
            const gap = Math.hypot(ox, oz);
            const ahead = ox * Math.sin(this.yaw) + oz * Math.cos(this.yaw);
            if (gap < 1.2 && ahead > gap * 0.55) targetSpeed *= 0.65;
        }
        this.moveSpeed = blockedByPlayer ? 0 : lerp(this.moveSpeed, targetSpeed, Math.min(1, dt * 5));
        const step = Math.min(distance, this.moveSpeed * dt);
        this.position.x += dx / distance * step;
        this.position.z += dz / distance * step;
        this.position.y = lerp(this.position.y, target.y, step / distance);
        this.phase += step * 9;
        this.animate(dt, step / dt);

        this.lookAt(null, dt);
        this.apply();
    }

    nextWaypoint() {
        const next = this.waypoint + this.direction;
        if (!this.loop && (next < 0 || next >= this.route.length)) return this.waypoint - this.direction;
        return (next + this.route.length) % this.route.length;
    }

    advance() {
        const next = this.nextWaypoint();
        if (!this.loop) this.direction = Math.sign(next - this.waypoint);
        this.waypoint = next;
    }

    face(target, dt, speed) {
        const delta = wrap(target - this.yaw);
        const step = clamp(delta * Math.min(1, dt * 8), -speed * dt, speed * dt);
        this.yaw += step;
        this.turnSpeed = Math.abs(step / dt);
    }

    updateSeat(dt) {
        const seat = this.seat;
        const { mixer, sit, seatedPose, idle, walk } = this.rig;
        this.turnSpeed = 0;
        if (this.seatStage === 'turn') {
            this.face(seat.yaw, dt, 1.9);
            this.animate(dt, 0);
            if (Math.abs(wrap(this.yaw - seat.yaw)) < 0.04) {
                this.seatStage = 'back';
                this.seatProgress = 0;
            }
        } else if (this.seatStage === 'back' || this.seatStage === 'exit') {
            this.seatProgress = Math.min(1, this.seatProgress + dt / 0.8);
            const t = this.seatProgress;
            const ramp = t * t * (3 - 2 * t);
            const exiting = this.seatStage === 'exit';
            const progress = exiting ? 1 - ramp : ramp;
            this.position.set(lerp(seat.approach.x, seat.x, progress), lerp(seat.approach.y, seat.y, progress), lerp(seat.approach.z, seat.z, progress));
            this.animate(dt, (exiting ? 1 : -1) * 0.43 * 4 * t * (1 - t));
            if (t === 1 && exiting) {
                seat.occupant = null;
                this.seat = null;
                this.seatCooldown = 40 + this.rng() * 35;
                this.advance();
            } else if (t === 1) {
                this.seatStage = 'sit';
                this.seatTime = 0.45;
                this.seatHold = 5 + this.rng() * 7;
                sit.reset().play();
                sit.paused = true;
            }
        } else {
            seatedPose.restore();
            if (this.seatTime >= 2.5 && this.seatTime < 3.5 && this.seatHold > 0) {
                this.seatHold -= dt;
                this.seatTime = 2.5 + (1 + Math.sin(this.seatHold * 1.5)) * 0.22;
            } else {
                this.seatTime += dt;
            }
            sit.time = Math.min(this.seatTime, 5.55);
            const weight = Math.min(clamp((sit.time - 0.45) / 0.32, 0, 1), clamp((5.55 - sit.time) / 0.35, 0, 1));
            sit.setEffectiveWeight(weight);
            idle.setEffectiveWeight(1 - weight);
            walk.setEffectiveWeight(0);
            mixer.update(dt);
            const seated = Math.min(clamp((sit.time - 1.5) / 0.8, 0, 1), clamp((4.55 - sit.time) / 0.8, 0, 1));
            seatedPose.fit(seat.height, seated * seated * (3 - 2 * seated));
            if (this.seatTime >= 5.55) {
                seatedPose.restore();
                sit.stop();
                this.seatStage = 'exit';
                this.seatProgress = 0;
            }
        }
        this.apply();
    }

    lookAt(target, dt) {
        let desiredYaw = 0;
        let desiredPitch = 0;
        if (target) {
            const dx = target[0] - this.position.x;
            const dz = target[2] - this.position.z;
            const dy = target[1] - this.position.y - 1.55;
            desiredYaw = clamp(wrap(Math.atan2(dx, dz) - this.yaw), -1.05, 1.05);
            desiredPitch = clamp(Math.atan2(dy, Math.hypot(dx, dz)), -0.42, 0.42);
        }
        this.headYaw = lerp(this.headYaw, desiredYaw, Math.min(1, dt * 3.2));
        this.headPitch = lerp(this.headPitch, desiredPitch, Math.min(1, dt * 3.2));
    }

    animate(dt, moveSpeed) {
        if (this.rig.kind === 'glb') {
            const pivot = Math.min(0.28, this.turnSpeed * 0.16);
            const targetWeight = clamp(Math.abs(moveSpeed) / 0.38 + pivot, 0, 1);
            this.rig.walkWeight = lerp(this.rig.walkWeight, targetWeight, 1 - Math.exp(-dt * 8));
            const weight = this.rig.walkWeight;
            this.rig.walk.setEffectiveWeight(weight);
            this.rig.idle.setEffectiveWeight(1 - weight);
            const playback = Math.abs(moveSpeed) > 0.04 ? moveSpeed / this.rig.strideSpeed : pivot * 1.8;
            this.rig.walk.setEffectiveTimeScale(playback);
            this.rig.mixer.update(dt);
            return;
        }
        const rig = this.rig;
        const swinging = this.state === 'walk' && moveSpeed > 0.05;
        const time = performance.now() * 0.001 + this.idleSeed;
        const swing = Math.sin(this.phase);
        const swingOpposite = Math.sin(this.phase + Math.PI);

        const stride = swinging ? 0.50 : 0;
        for (const leg of rig.legs) {
            const wave = leg.side < 0 ? swing : swingOpposite;
            leg.hipPivot.rotation.x = wave * stride;
            leg.knee.rotation.x = Math.max(0, -wave) * 0.68 * (swinging ? 1 : 0);
        }

        const armSwing = swinging ? 0.30 : 0;
        for (const arm of rig.arms) {
            const wave = arm.side < 0 ? swingOpposite : swing;
            arm.shoulder.rotation.x = wave * armSwing;
            arm.elbow.rotation.x = -0.12 - Math.max(0, wave) * 0.18 * (swinging ? 1 : 0);
        }

        if (swinging) {
            const bob = Math.abs(Math.sin(this.phase)) * 0.022;
            rig.hips.position.y = 0.92 + bob;
            rig.hips.rotation.z = Math.sin(this.phase) * 0.018;
            rig.torso.rotation.y = -Math.sin(this.phase) * 0.055;
            rig.torso.rotation.x = 0.02;
        } else {
            // Idle: realistic breathing, weight shift and relaxed arms
            const breath = Math.sin(time * 1.2) * 0.006;
            rig.hips.position.y = 0.92 + breath;
            rig.hips.rotation.z = lerp(rig.hips.rotation.z, Math.sin(time * 0.3 + this.bobOffset) * 0.025, Math.min(1, dt * 1.5));
            rig.torso.rotation.y = lerp(rig.torso.rotation.y, Math.sin(time * 0.4 + this.idleSeed) * 0.03, Math.min(1, dt * 2));
            rig.torso.rotation.x = 0.018;
            for (const arm of rig.arms) {
                arm.shoulder.rotation.x = lerp(arm.shoulder.rotation.x, 0.03, Math.min(1, dt * 2.5));
                arm.elbow.rotation.x = lerp(arm.elbow.rotation.x, -0.15, Math.min(1, dt * 2.5));
            }
        }

        rig.headPivot.rotation.y = this.headYaw;
        rig.headPivot.rotation.x = this.headPitch;
        rig.headPivot.rotation.z = Math.sin(time * 0.35 + this.idleSeed) * 0.018;
    }

    apply() {
        this.rig.root.position.copy(this.position);
        this.rig.root.rotation.y = this.yaw;
    }

    dispose() {
        this.rig.root.parent?.remove(this.rig.root);
        if (this.seat) this.seat.occupant = null;
        if (this.rig.kind === 'glb') {
            this.rig.mixer?.stopAllAction();
            this.rig.root.traverse((object) => {
                if (!object.isMesh) return;
                object.skeleton?.dispose();
                if (Array.isArray(object.material)) object.material.forEach((material) => material?.dispose());
                else object.material?.dispose();
            });
            this.rig.mixer = null;
        }
    }
}

function createContactShadows(count) {
    const size = 32;
    const pixels = new Uint8Array(size * size * 4);
    for (let row = 0; row < size; row++) {
        for (let column = 0; column < size; column++) {
            const radius = Math.hypot((column + 0.5) / size * 2 - 1, (row + 0.5) / size * 2 - 1);
            pixels[(row * size + column) * 4 + 3] = Math.round(83 * Math.max(0, 1 - radius * radius) ** 3);
        }
    }
    const texture = new THREE.DataTexture(pixels, size, size);
    texture.magFilter = THREE.LinearFilter;
    texture.minFilter = THREE.LinearFilter;
    texture.needsUpdate = true;
    const geometry = new THREE.PlaneGeometry(0.92, 0.74).rotateX(-Math.PI / 2);
    const material = new THREE.MeshBasicMaterial({ map: texture, transparent: true, depthWrite: false, toneMapped: false });
    const shadows = new THREE.InstancedMesh(geometry, material, count);
    shadows.instanceMatrix.setUsage(THREE.DynamicDrawUsage);
    shadows.frustumCulled = false;
    shadows.raycast = () => {};
    return shadows;
}

export class AmbientVisitors {
    constructor(scene, manifest = {}, quality = {}, { playerSpawn, loader, floorAt, seats = [] } = {}) {
        this.loader = loader;
        this.avatarModels = [];
        this.disposed = false;
        const settings = manifest.ambient_visitors || {};
        const cap = { low: 4, medium: 6, high: 10 }[quality.level] ?? 6;
        const requested = Number(settings.count ?? 6);
        const count = settings.enabled === false || manifest.placement_mode
            ? 0 : clamp(Number.isFinite(requested) ? Math.round(requested) : 6, 0, cap);

        this.assets = new VisitorAssets();
        this.visitors = [];
        this.group = new THREE.Group();
        this.group.name = 'VE03_AMBIENT_VISITORS';

        const routes = count > 0 && floorAt ? connectVisitorRoutes(manifest, floorAt, playerSpawn, seats) : [];
        if (!routes.length) return;
        const rng = makeRng(0x5eed1a7 + routes.length * 977);
        for (let index = 0; index < count; index++) {
            const routeIndex = index % routes.length;
            const visitorsOnRoute = Math.ceil((count - routeIndex) / routes.length);
            const fraction = (Math.floor(index / routes.length) + 0.45) / visitorsOnRoute;
            const rig = buildVisitor(this.assets, rng, index);
            const visitor = new Visitor(rig, routes[routeIndex], makeRng(0xabc000 + index * 7919), index, fraction);
            this.visitors.push(visitor);
            this.group.add(rig.root);
        }
        this.shadows = createContactShadows(this.visitors.length);
        this.shadowMatrix = new THREE.Matrix4();
        this.group.add(this.shadows);
        this.updateShadows();
        scene.add(this.group);
    }

    updateShadows() {
        if (!this.shadows) return;
        this.visitors.forEach(({ position, yaw }, index) => {
            this.shadowMatrix.makeRotationY(yaw).setPosition(position.x, position.y + 0.016, position.z);
            this.shadows.setMatrixAt(index, this.shadowMatrix);
        });
        this.shadows.instanceMatrix.needsUpdate = true;
    }

    get count() {
        return this.visitors.length;
    }

    async loadAvatars(urls = []) {
        if (!this.loader || !Array.isArray(urls) || !this.visitors.length) return 0;

        const loaded = await Promise.allSettled([...new Set(urls)].map((url) => this.loader.loadAsync(url)));
        for (const result of loaded) {
            if (result.status === 'rejected') {
                console.warn('VE-03 visitor model could not load.', result.reason);
                continue;
            }
            const { scene, animations } = result.value;
            const idle = animations.find((clip) => clip.name === 'Idle_Standing');
            const walk = animations.find((clip) => clip.name === 'Walk_Relaxed');
            if (this.disposed || !scene || !idle || !walk) {
                disposeObjectTree(scene);
                continue;
            }
            const floor = new THREE.Box3().setFromObject(scene, true).min.y;
            const sit = animations.find((clip) => clip.name === 'Sit_Stand');
            this.avatarModels.push({ scene, idle, walk, sit, floor });
        }
        if (this.avatarModels.length) {
            this.visitors.forEach((visitor, index) => visitor.attachAvatar(this.avatarModels[index % this.avatarModels.length]));
        }
        return this.avatarModels.length;
    }

    update(delta, playerPosition = null) {
        if (this.visitors.length === 0) return;
        const dt = Math.min(0.05, Math.max(0, delta));
        if (dt === 0) return;
        for (const visitor of this.visitors) {
            visitor.update(dt, playerPosition, this.visitors);
        }
        this.updateShadows();
    }

    dispose() {
        for (const visitor of this.visitors) visitor.dispose();
        this.visitors = [];
        this.disposed = true;
        if (this.shadows) {
            this.shadows.geometry.dispose();
            this.shadows.material.map.dispose();
            this.shadows.material.dispose();
            this.shadows.dispose();
        }
        for (const model of this.avatarModels) disposeObjectTree(model.scene);
        this.avatarModels = [];
        this.group.parent?.remove(this.group);
        this.assets.dispose();
    }
}
