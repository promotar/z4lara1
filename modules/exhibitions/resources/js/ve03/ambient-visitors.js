// Ambient visitors for the VE-03 walkthrough.
//
// The hall manifest may publish a `visitor_route` (a closed loop of waypoints,
// each with an optional artwork to look at). This module turns that data into
// a small group of procedurally built, semi-realistic visitors who walk the
// route, stop in front of works, turn their head towards the piece and move on.
//
// Everything is client-side: no extra download, no database rows, and the
// figures are removed the moment the viewer is disposed.

import * as THREE from 'three';
import { clone as cloneSkeleton } from 'three/addons/utils/SkeletonUtils.js';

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
    constructor(rig, route, rng, index) {
        this.rig = rig;
        this.route = route;
        this.rng = rng;
        this.index = index;
        this.position = new THREE.Vector3();
        this.yaw = 0;
        this.phase = rng() * TAU;
        this.speed = 0.52 + rng() * 0.34;
        this.waypoint = Math.floor(rng() * route.length);
        this.direction = rng() < 0.5 ? 1 : -1;
        this.state = 'walk';
        this.timer = 0;
        this.gaze = null;
        this.headYaw = 0;
        this.headPitch = 0;
        this.bodyTargetYaw = 0;
        this.idleSeed = rng() * 10;
        this.bobOffset = rng() * 10;
        this.startDelay = index * 0.6 + rng() * 1.2;
        this.pausedByPlayer = 0;

        const start = route[this.waypoint];
        this.position.set(start.x, 0, start.z);
        this.yaw = this.routeYaw(this.waypoint, this.direction);
        this.apply();
    }

    attachAvatar(models) {
        if (!models || models.length === 0) return;
        const model = models[this.index % models.length];
        const root = cloneSkeleton(model.scene);
        const targetHeight = 1.73 * (this.rig.heightScale || 1);
        const sourceHeight = Number(model.scene.userData.ve03Height) || 1.75;
        root.scale.setScalar(targetHeight / sourceHeight);

        // Each visitor gets its own material instances so a quiet tint shift
        // keeps six figures from looking like six copies of the same person.
        const tint = 0.88 + ((this.index * 37) % 100) / 100 * 0.18;
        root.traverse((object) => {
            if (!object.isMesh) return;
            object.raycast = () => {};
            object.castShadow = false;
            object.frustumCulled = true;
            if (object.material) {
                const material = object.material.clone();
                if (material.color) material.color.multiplyScalar(tint);
                object.material = material;
            }
        });

        const parent = this.rig.root.parent;
        if (parent) parent.remove(this.rig.root);
        this.proceduralRoot = this.rig.root;

        const mixer = new THREE.AnimationMixer(root);
        const clips = model.animations || [];
        const idleClip = clips.find((clip) => /idle/i.test(clip.name || ''));
        const walkClip = clips.find((clip) => /walk_relaxed/i.test(clip.name || ''))
            || clips.find((clip) => /walk/i.test(clip.name || ''));
        const idle = idleClip ? mixer.clipAction(idleClip) : null;
        const walk = walkClip ? mixer.clipAction(walkClip) : null;
        idle?.play();
        walk?.play();
        walk?.setEffectiveWeight(0);

        this.rig = {
            kind: 'glb',
            root,
            mixer,
            idle,
            walk,
            heightScale: this.rig.heightScale || 1,
            walkWeight: 0,
        };
        parent?.add(root);
        this.apply();
    }

    routeYaw(index, direction) {
        const target = this.route[(index + (direction > 0 ? 1 : -1) + this.route.length) % this.route.length];
        return Math.atan2(target.x - this.position.x, target.z - this.position.z);
    }

    update(dt, playerPosition, others) {
        if (this.startDelay > 0) {
            this.startDelay -= dt;
            this.animate(dt, 0);
            return;
        }

        const distanceToPlayer = playerPosition ? Math.hypot(
            this.position.x - playerPosition.x,
            this.position.z - playerPosition.z,
        ) : Infinity;
        const blockedByPlayer = distanceToPlayer < 0.95;
        this.pausedByPlayer = blockedByPlayer ? 1 : Math.max(0, this.pausedByPlayer - dt * 2);

        if (this.state === 'view') {
            this.timer -= dt;
            this.animate(dt, 0);
            this.face(this.bodyTargetYaw, dt, 1.8);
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

        if (distance < 0.24) {
            // Arrived: sometimes stop and study the work assigned to the point.
            if (target.gaze && this.rng() < 0.62 && this.pausedByPlayer === 0) {
                this.state = 'view';
                this.timer = 4 + this.rng() * 5.5;
                this.gaze = target.gaze;
                this.bodyTargetYaw = Math.atan2(target.gaze[0] - this.position.x, target.gaze[2] - this.position.z);
                return;
            }
            this.advance();
            return;
        }

        const desired = Math.atan2(dx, dz);
        this.face(desired, dt, 2.6);

        const alignment = Math.cos(wrap(desired - this.yaw));
        if (alignment > 0.72 && !blockedByPlayer) {
            let factor = 1;
            for (const other of others) {
                if (other === this) continue;
                const ox = other.position.x - this.position.x;
                const oz = other.position.z - this.position.z;
                const d = Math.hypot(ox, oz);
                if (d > 0.01 && d < 0.75) {
                    const ahead = (ox * Math.sin(this.yaw) + oz * Math.cos(this.yaw)) / d;
                    if (ahead > 0.4) factor = Math.min(factor, 0.35);
                }
            }
            const step = this.speed * factor * dt;
            this.position.x += Math.sin(this.yaw) * step;
            this.position.z += Math.cos(this.yaw) * step;
            this.phase += dt * (2.1 + this.speed * 2.2) * factor;
            this.animate(dt, factor);
        } else {
            this.animate(dt, 0);
        }

        this.lookAt(null, dt);
        this.apply();
    }

    advance() {
        this.waypoint = (this.waypoint + this.direction + this.route.length) % this.route.length;
    }

    face(target, dt, speed) {
        const delta = wrap(target - this.yaw);
        const step = clamp(delta, -speed * dt, speed * dt);
        this.yaw += step;
    }

    lookAt(target, dt) {
        let desiredYaw = 0;
        let desiredPitch = 0;
        if (target) {
            const dx = target[0] - this.position.x;
            const dz = target[2] - this.position.z;
            const dy = (target[1] || 1.6) - 1.55;
            desiredYaw = clamp(wrap(Math.atan2(dx, dz) - this.yaw), -1.05, 1.05);
            desiredPitch = clamp(Math.atan2(dy, Math.hypot(dx, dz)), -0.42, 0.42);
        }
        this.headYaw = lerp(this.headYaw, desiredYaw, Math.min(1, dt * 3.2));
        this.headPitch = lerp(this.headPitch, desiredPitch, Math.min(1, dt * 3.2));
    }

    animate(dt, moveFactor) {
        if (this.rig.kind === 'glb') {
            const moving = this.state === 'walk' && moveFactor > 0.05;
            this.rig.walkWeight = lerp(this.rig.walkWeight || 0, moving ? 1 : 0, Math.min(1, dt * 4));
            const weight = this.rig.walkWeight;
            this.rig.walk?.setEffectiveWeight(weight);
            this.rig.idle?.setEffectiveWeight(1 - weight);
            if (this.rig.walk) this.rig.walk.setEffectiveTimeScale(clamp(this.speed / 0.85, 0.7, 1.5));
            this.rig.mixer.update(dt);
            return;
        }
        const rig = this.rig;
        const swinging = this.state === 'walk' && moveFactor > 0.05;
        const time = performance.now() * 0.001 + this.idleSeed;
        const swing = Math.sin(this.phase);
        const swingOpposite = Math.sin(this.phase + Math.PI);

        const stride = swinging ? 0.5 : 0;
        for (const leg of rig.legs) {
            const wave = leg.side < 0 ? swing : swingOpposite;
            leg.hipPivot.rotation.x = wave * stride;
            leg.knee.rotation.x = Math.max(0, -wave) * 0.7 * (swinging ? 1 : 0);
        }

        const armSwing = swinging ? 0.36 : 0;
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
            // Idle: slow breathing, a small weight shift and relaxed arms.
            const breath = Math.sin(time * 1.5) * 0.006;
            rig.hips.position.y = 0.92 + breath;
            rig.hips.rotation.z = lerp(rig.hips.rotation.z, Math.sin(time * 0.5 + this.bobOffset) * 0.012, Math.min(1, dt * 2));
            rig.torso.rotation.y = lerp(rig.torso.rotation.y, Math.sin(time * 0.4 + this.idleSeed) * 0.02, Math.min(1, dt * 2));
            rig.torso.rotation.x = 0.012;
            for (const arm of rig.arms) {
                arm.shoulder.rotation.x = lerp(arm.shoulder.rotation.x, 0.02, Math.min(1, dt * 3));
                arm.elbow.rotation.x = lerp(arm.elbow.rotation.x, -0.14, Math.min(1, dt * 3));
            }
        }

        rig.headPivot.rotation.y = this.headYaw;
        rig.headPivot.rotation.x = this.headPitch;
        rig.headPivot.rotation.z = Math.sin(time * 0.35 + this.idleSeed) * 0.012;
    }

    apply() {
        this.rig.root.position.set(this.position.x, 0, this.position.z);
        this.rig.root.rotation.y = this.yaw;
    }

    dispose() {
        this.rig.root.parent?.remove(this.rig.root);
        this.proceduralRoot?.parent?.remove(this.proceduralRoot);
        if (this.rig.kind === 'glb') {
            this.rig.mixer?.stopAllAction();
            this.rig.root.traverse((object) => {
                if (!object.isMesh) return;
                if (Array.isArray(object.material)) object.material.forEach((material) => material?.dispose());
                else object.material?.dispose();
            });
            this.rig.mixer = null;
        }
    }
}

export class AmbientVisitors {
    constructor(scene, manifest = {}, quality = {}, { playerSpawn = null, loader = null } = {}) {
        this.scene = scene;
        this.loader = loader;
        this.avatarModels = [];
        this.route = Array.isArray(manifest.visitor_route) ? manifest.visitor_route.filter((point) => (
            point && Number.isFinite(Number(point.x)) && Number.isFinite(Number(point.z))
        )) : [];
        const settings = manifest.ambient_visitors || {};
        const tierCounts = { low: 2, medium: 4, high: 6 };
        const defaultCount = tierCounts[quality.level] ?? 4;
        const requested = settings.count === undefined || settings.count === null
            ? defaultCount
            : Number(settings.count);
        // The skinned avatars are heavier than the procedural rigs, so the
        // configured count is always capped by the device tier.
        const cap = tierCounts[quality.level] ?? 4;
        const wanted = Number.isFinite(requested) ? Math.round(requested) : defaultCount;
        const count = settings.enabled === false ? 0 : clamp(Math.min(wanted, cap), 0, 10);

        this.assets = new VisitorAssets();
        this.visitors = [];
        this.playerSpawn = playerSpawn;
        this.group = new THREE.Group();
        this.group.name = 'VE03_AMBIENT_VISITORS';

        if (this.route.length >= 4 && count > 0) {
            const rng = makeRng(0x5eed1a7 + this.route.length * 977);
            for (let index = 0; index < count; index++) {
                const rig = buildVisitor(this.assets, rng, index);
                const visitor = new Visitor(rig, this.route, makeRng(0xabc000 + index * 7919), index);
                this.visitors.push(visitor);
                this.group.add(rig.root);
            }
            this.scene.add(this.group);
        }
    }

    get count() {
        return this.visitors.length;
    }

    /**
     * Replaces the procedural figures with the licensed GLB avatars as soon as
     * they arrive. The procedural rigs remain on screen (and as a fallback)
     * until then, and stay if the download fails.
     */
    async loadAvatars(urls = [], timeoutMs = 12000) {
        if (!this.loader || !Array.isArray(urls) || urls.length === 0 || this.visitors.length === 0) return 0;

        const loading = Promise.all(urls.map((url) => this.loader.loadAsync(url).catch(() => null)));
        const timeout = new Promise((resolve) => setTimeout(() => resolve([]), timeoutMs));
        const loaded = await Promise.race([loading, timeout]);
        const models = loaded.filter((gltf) => gltf && gltf.scene);
        if (models.length === 0) return 0;

        for (const model of models) {
            const box = new THREE.Box3().setFromObject(model.scene);
            model.scene.userData.ve03Height = Math.max(0.5, box.max.y - box.min.y);
        }
        this.avatarModels = models;
        this.visitors.forEach((visitor) => visitor.attachAvatar(models));
        return models.length;
    }

    update(delta, playerPosition = null) {
        if (this.visitors.length === 0) return;
        const dt = Math.min(0.05, Math.max(0, delta));
        if (dt === 0) return;
        for (const visitor of this.visitors) {
            visitor.update(dt, playerPosition, this.visitors);
        }
    }

    dispose() {
        for (const visitor of this.visitors) visitor.dispose();
        this.visitors = [];
        for (const model of this.avatarModels) {
            model.scene.traverse((object) => {
                if (!object.isMesh) return;
                object.geometry?.dispose();
                const materials = Array.isArray(object.material) ? object.material : [object.material];
                for (const material of materials) material?.dispose();
            });
        }
        this.avatarModels = [];
        this.group.parent?.remove(this.group);
        this.assets.dispose();
    }
}
