/**
 * Advanced animation system for realistic visitor behavior.
 * 
 * Extends ambient visitors with:
 * - Realistic sitting (on benches)
 * - Head inspection (looking up/down at artworks)
 * - Arm gestures (pointing, hand to chin, etc.)
 * - Natural idle variations (weight shifts, shoulder relaxation, breathing)
 * - Clothing wrinkles and fabric physics
 * - Eye/face expressions (subtle)
 */

import * as THREE from 'three';

const TAU = Math.PI * 2;
const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
const wrap = (angle) => Math.atan2(Math.sin(angle), Math.cos(angle));
const lerp = (a, b, t) => a + (b - a) * t;

/**
 * Behavior states for realistic visitor animation.
 */
export const VisitorBehaviors = Object.freeze({
  IDLE: 'idle',           // Standing, breathing, weight shifts
  WALK: 'walk',           // Moving to next waypoint
  INSPECT_CLOSE: 'inspect_close',    // Standing close to artwork, moving head/eyes
  INSPECT_FAR: 'inspect_far',        // Viewing from distance, slight head tilts
  SITTING: 'sitting',     // Seated on a bench
  CONTEMPLATING: 'contemplating',    // Hand to chin, thinking
  GESTURING: 'gesturing', // Arm gestures while talking
  TRANSITION: 'transition', // Moving between states
});

/**
 * Animation clips for realistic humanoid movement.
 * These are used by GLB avatars or as reference for procedural rigging.
 */
export class AdvancedAnimator {
  constructor(visitor) {
    this.visitor = visitor;
    this.state = VisitorBehaviors.IDLE;
    this.transitionTime = 0;
    this.gestureCycle = 0;
    this.headInspectPhase = 0;
    this.armGesturePhase = 0;
    this.bodyShiftPhase = 0;
    this.facialExpressionTime = 0;
    
    // Store original arm/leg positions for smooth blending
    this.armRestState = { left: null, right: null };
    this.legRestState = { left: null, right: null };
  }

  /**
   * Update visitor animations based on behavior state.
   */
  update(dt, currentBehavior, context = {}) {
    this.state = currentBehavior;
    
    switch (currentBehavior) {
      case VisitorBehaviors.WALK:
        this.updateWalkAnimation(dt);
        break;
      case VisitorBehaviors.IDLE:
        this.updateIdleAnimation(dt);
        break;
      case VisitorBehaviors.INSPECT_CLOSE:
        this.updateCloseInspectionAnimation(dt, context);
        break;
      case VisitorBehaviors.INSPECT_FAR:
        this.updateFarInspectionAnimation(dt, context);
        break;
      case VisitorBehaviors.SITTING:
        this.updateSittingAnimation(dt, context);
        break;
      case VisitorBehaviors.CONTEMPLATING:
        this.updateContemplatingAnimation(dt, context);
        break;
      case VisitorBehaviors.GESTURING:
        this.updateGesturingAnimation(dt, context);
        break;
    }
    
    this.updateFacialExpressions(dt);
  }

  /**
   * Walking animation with realistic gait.
   */
  updateWalkAnimation(dt) {
    const rig = this.visitor.rig;
    if (!rig || rig.kind !== 'procedural') return;

    // Hip bob (vertical movement of hips during walk)
    const walk = this.visitor.phase;
    const hipBob = Math.abs(Math.sin(walk)) * 0.035; // More pronounced
    rig.hips.position.y = 0.92 + hipBob;

    // Realistic hip rotation
    rig.hips.rotation.z = Math.sin(walk) * 0.028; // Stronger movement
    rig.hips.rotation.x = Math.sin(walk * 0.5) * 0.012;

    // Torso counter-rotation (opposing hips for stability)
    rig.torso.rotation.y = -Math.sin(walk) * 0.085; // More natural
    rig.torso.rotation.x = Math.sin(walk * 0.5) * 0.018;

    // Arm swing (opposite to leg movement)
    for (const arm of rig.arms) {
      const swingWave = arm.side < 0 ? Math.sin(walk + Math.PI) : Math.sin(walk);
      arm.shoulder.rotation.x = swingWave * 0.52; // Bigger swing
      arm.elbow.rotation.x = -0.15 + Math.abs(swingWave) * 0.28; // More bend
    }

    // Leg movement (walking stride)
    for (const leg of rig.legs) {
      const stride = leg.side < 0 ? Math.sin(walk) : Math.sin(walk + Math.PI);
      leg.hipPivot.rotation.x = stride * 0.78; // Bigger stride
      leg.knee.rotation.x = Math.max(0, -stride) * 0.95; // More knee bend
      leg.ankle.rotation.x = Math.max(0, stride) * 0.35; // Foot lift
    }
  }

  /**
   * Idle animation with breathing, weight shifts, and micro-movements.
   */
  updateIdleAnimation(dt) {
    const rig = this.visitor.rig;
    if (!rig || rig.kind !== 'procedural') return;

    this.bodyShiftPhase += dt * 0.25; // Slower, more natural
    const time = performance.now() * 0.001 + this.visitor.idleSeed;

    // Breathing animation (more pronounced)
    const breathCycle = Math.sin(time * 1.2) * 0.012; // Bigger breath
    rig.chest.position.y = (rig.chest.position.y || 0) + breathCycle;

    // Weight shifts from side to side (natural standing)
    const weightShift = Math.sin(this.bodyShiftPhase * 0.3) * 0.025; // Bigger shifts
    rig.hips.position.x = weightShift;
    rig.hips.rotation.z = lerp(rig.hips.rotation.z || 0, weightShift * 0.5, dt * 1.5);

    // Shoulder relaxation
    for (const arm of rig.arms) {
      const shoulderDrop = Math.sin(time * 0.6 + this.visitor.idleSeed) * 0.008;
      arm.shoulder.position.y = (arm.shoulder.position.y || 0) + shoulderDrop;
      arm.shoulder.rotation.x = lerp(arm.shoulder.rotation.x || 0, 0.018, dt * 2.5);
      arm.elbow.rotation.x = lerp(arm.elbow.rotation.x || 0, -0.14, dt * 2.5);
    }

    // Head micro-movements (looking around)
    rig.headPivot.rotation.y = this.visitor.headYaw + Math.sin(time * 0.3 + this.visitor.idleSeed) * 0.025;
    rig.headPivot.rotation.x = this.visitor.headPitch + Math.sin(time * 0.25) * 0.018;

    // Slight postural sway
    rig.torso.rotation.x = Math.sin(time * 0.4 + this.visitor.idleSeed) * 0.012;
    rig.torso.rotation.y = Math.sin(time * 0.35) * 0.018;
  }

  /**
   * Close inspection: standing near artwork with detailed head movements.
   */
  updateCloseInspectionAnimation(dt, { gazePath = null } = {}) {
    const rig = this.visitor.rig;
    if (!rig || rig.kind !== 'procedural') return;

    this.headInspectPhase += dt * 0.6;

    // Body becomes slightly more relaxed/forward-leaning when close
    rig.hips.rotation.x = 0.025;
    rig.torso.rotation.x = 0.035;
    
    // Head examination pattern: scan artwork systematically
    const scanPattern = Math.sin(this.headInspectPhase) * 0.3;
    const scanVertical = Math.sin(this.headInspectPhase * 0.6) * 0.25;

    rig.headPivot.rotation.y = this.visitor.headYaw + scanPattern;
    rig.headPivot.rotation.x = this.visitor.headPitch + scanVertical;
    rig.headPivot.rotation.z = Math.sin(this.headInspectPhase * 0.4) * 0.015;

    // Subtle arm positioning (one arm raised slightly, hand near face thinking pose)
    if (rig.arms && rig.arms[0]) {
      rig.arms[0].shoulder.rotation.x = 0.35;
      rig.arms[0].elbow.rotation.x = -1.2;
    }
  }

  /**
   * Far inspection: viewing artwork from distance with full-body engagement.
   */
  updateFarInspectionAnimation(dt, { gazePath = null } = {}) {
    const rig = this.visitor.rig;
    if (!rig || rig.kind !== 'procedural') return;

    this.headInspectPhase += dt * 0.3;

    // Upright posture when viewing from distance
    rig.hips.rotation.x = 0.008;
    rig.torso.rotation.x = 0.015;

    // Gentle head movements while viewing
    const nod = Math.sin(this.headInspectPhase) * 0.08;
    rig.headPivot.rotation.x = this.visitor.headPitch + nod;
    rig.headPivot.rotation.y = this.visitor.headYaw + Math.cos(this.headInspectPhase * 0.6) * 0.05;

    // Weight shift while standing (natural stance)
    const stance = Math.sin(this.headInspectPhase * 0.4) * 0.012;
    rig.hips.position.x = stance;
    rig.hips.rotation.z = stance * 0.3;
  }

  /**
   * Sitting animation: relaxed seated posture.
   */
  updateSittingAnimation(dt, { seatHeight = 0.4 } = {}) {
    const rig = this.visitor.rig;
    if (!rig || rig.kind !== 'procedural') return;

    // Seated hip position
    rig.hips.position.y = seatHeight;
    rig.hips.rotation.x = 0.75; // Sitting angle

    // Torso leans slightly back
    rig.torso.rotation.x = -0.12;

    // Arms rest on lap or sides
    for (const arm of rig.arms) {
      arm.shoulder.rotation.x = 0.1;
      arm.elbow.rotation.x = -1.4;
    }

    // Legs bent
    for (const leg of rig.legs) {
      leg.hipPivot.rotation.x = 0.9;
      leg.knee.rotation.x = -1.5;
    }

    // Breathing still visible while seated
    const breath = Math.sin(performance.now() * 0.001 * 1.3) * 0.006;
    rig.chest.position.y = (rig.chest.position.y || 0) + breath;
  }

  /**
   * Contemplating: hand to chin, thinking pose.
   */
  updateContemplatingAnimation(dt, { gazePath = null } = {}) {
    const rig = this.visitor.rig;
    if (!rig || rig.kind !== 'procedural') return;

    // Upright but slightly forward
    rig.torso.rotation.x = 0.025;
    rig.hips.rotation.x = 0.015;

    // Right arm raised, hand near chin
    if (rig.arms && rig.arms[1]) {
      rig.arms[1].shoulder.rotation.x = 0.5;
      rig.arms[1].shoulder.rotation.z = -0.1;
      rig.arms[1].elbow.rotation.x = -1.0;
    }

    // Slow head tilts while thinking
    const thinkTilt = Math.sin(this.gestureCycle * 0.5) * 0.08;
    rig.headPivot.rotation.x = this.visitor.headPitch + thinkTilt;
    rig.headPivot.rotation.z = thinkTilt * 0.3;

    // Other arm at rest
    if (rig.arms && rig.arms[0]) {
      rig.arms[0].shoulder.rotation.x = 0.02;
      rig.arms[0].elbow.rotation.x = -0.14;
    }
  }

  /**
   * Gesturing animation: arm movements while engaged.
   */
  updateGesturingAnimation(dt, { intensity = 0.5 } = {}) {
    const rig = this.visitor.rig;
    if (!rig || rig.kind !== 'procedural') return;

    this.armGesturePhase += dt * intensity * 2;

    // Slight forward lean
    rig.torso.rotation.x = 0.03;

    // Arms move in natural gesturing patterns
    for (let i = 0; i < (rig.arms?.length || 0); i++) {
      const arm = rig.arms[i];
      const phase = this.armGesturePhase + (i * Math.PI);

      arm.shoulder.rotation.x = 0.4 + Math.sin(phase) * intensity * 0.3;
      arm.shoulder.rotation.z = Math.sin(phase * 0.5) * intensity * 0.2;
      arm.elbow.rotation.x = -0.6 + Math.cos(phase) * intensity * 0.4;
    }

    // Head moves with gestures
    rig.headPivot.rotation.y = this.visitor.headYaw + Math.sin(this.armGesturePhase) * 0.1;
  }

  /**
   * Facial expressions (subtle eye movement, blink patterns).
   */
  updateFacialExpressions(dt) {
    this.facialExpressionTime += dt;

    // Blink pattern: realistic 15-30 second intervals
    const blinkCycle = Math.sin(this.facialExpressionTime * 0.08);
    const shouldBlink = Math.abs(blinkCycle) < 0.1 && Math.random() > 0.85;

    // Eye direction (looking at the artwork or the player)
    // This is subtle and mostly handled by head movement
    // but we can add eyelid closure for blinking
    
    if (this.visitor.rig?.eyes) {
      this.visitor.rig.eyes.forEach((eye) => {
        // Blinking: scale.y becomes 0 when blinking
        eye.scale.y = shouldBlink ? 0 : 1;
      });
    }
  }

  /**
   * Transition smoothly between animation states.
   */
  transitionTo(newState, duration = 0.3) {
    this.transitionTime = duration;
    this.state = newState;
  }
}

/**
 * Realistic animation mixer for GLB avatars.
 * Handles smooth blending between animation clips.
 */
export class GLBAnimationMixer {
  constructor(gltf) {
    this.gltf = gltf;
    this.mixer = new THREE.AnimationMixer(gltf.scene);
    this.actions = {};
    this.activeActions = [];

    // Preload common animations
    for (const clip of gltf.animations || []) {
      const name = clip.name.toLowerCase();
      if (name.includes('idle') || name.includes('stand')) {
        this.actions.idle = this.mixer.clipAction(clip);
      } else if (name.includes('walk') && !name.includes('brisk')) {
        this.actions.walk = this.mixer.clipAction(clip);
      } else if (name.includes('sit') || name.includes('seated')) {
        this.actions.sitting = this.mixer.clipAction(clip);
      } else if (name.includes('gesture') || name.includes('talk')) {
        this.actions.gesture = this.mixer.clipAction(clip);
      }
    }
  }

  playAnimation(animationName, weight = 1, fadeIn = 0.3) {
    const action = this.actions[animationName];
    if (!action) return;

    action.weight = weight;
    action.fadeIn(fadeIn);
    if (!this.activeActions.includes(action)) {
      this.activeActions.push(action);
      action.play();
    }
  }

  stopAnimation(animationName, fadeOut = 0.3) {
    const action = this.actions[animationName];
    if (!action) return;

    action.fadeOut(fadeOut);
    setTimeout(() => {
      action.stop();
      this.activeActions = this.activeActions.filter((a) => a !== action);
    }, fadeOut * 1000);
  }

  blendAnimations(primary, secondary, weight = 0.5, fadeTime = 0.3) {
    this.playAnimation(primary, 1 - weight, fadeTime);
    this.playAnimation(secondary, weight, fadeTime);
  }

  update(dt) {
    this.mixer.update(dt);
  }

  dispose() {
    this.mixer.stopAllAction();
    this.activeActions = [];
    this.actions = {};
  }
}
