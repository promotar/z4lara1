/**
 * Enhanced visitor manager for realistic humanoid characters.
 * 
 * This module bridges photorealistic avatars with the existing visitor behavior system.
 * Features:
 * - Dynamic avatar selection based on visitor index
 * - Realistic behavior scheduling (sitting, inspecting, gesturing)
 * - Expression morphs based on artwork context
 * - Adaptive quality LOD
 */

import * as THREE from 'three';
import { AdvancedAnimator, VisitorBehaviors } from './advanced-visitor-animations.js';
import { AvatarLibrary, AvatarAnimationController, generateVisitorProfile } from './photorealistic-avatars.js';

const TAU = Math.PI * 2;
const clamp = (v, min, max) => Math.min(max, Math.max(min, v));
const lerp = (a, b, t) => a + (b - a) * t;

/**
 * Behavior schedule for realistic visitor interactions.
 */
const BEHAVIOR_SCHEDULE = [
  { state: VisitorBehaviors.WALK, minDuration: 2, maxDuration: 6 },
  { state: VisitorBehaviors.IDLE, minDuration: 1, maxDuration: 3 },
  { state: VisitorBehaviors.INSPECT_CLOSE, minDuration: 3, maxDuration: 8 },
  { state: VisitorBehaviors.SITTING, minDuration: 5, maxDuration: 15 },
  { state: VisitorBehaviors.CONTEMPLATING, minDuration: 2, maxDuration: 5 },
  { state: VisitorBehaviors.GESTURING, minDuration: 1, maxDuration: 3 },
];

/**
 * Realistic visitor with photorealistic avatar and advanced behaviors.
 */
export class RealisticVisitor {
  constructor(options = {}) {
    this.position = new THREE.Vector3(options.position?.[0] || 0, 0, options.position?.[2] || 0);
    this.yaw = options.yaw || 0;
    this.pitch = options.pitch || 0;

    // Avatar and rig
    this.rig = null;
    this.avatar = null;
    this.avatarRig = null;

    // Behavior system
    this.animator = null;
    this.animationController = null;
    this.currentBehavior = VisitorBehaviors.IDLE;
    this.behaviorTimer = 0;
    this.behaviorSchedule = this._generateBehaviorSchedule();
    this.scheduleIndex = 0;

    // Movement and physics
    this.velocity = new THREE.Vector3();
    this.speed = 0.75; // m/s
    this.route = options.route || [];
    this.waypoint = 0;
    this.direction = 1;

    // Visitor profile
    this.profile = generateVisitorProfile(options.seed || Math.random());
    
    // Gaze and head tracking
    this.headYaw = 0;
    this.headPitch = 0;
    this.gazeTarget = null;

    // Idle variations
    this.idleSeed = Math.random();
    this.idlePhase = Math.random() * TAU;

    // State tracking
    this.paused = false;
    this.visibilityMask = 0xffffffff;
  }

  /**
   * Initialize avatar and animations.
   */
  async initializeAvatar(avatarLibrary) {
    if (this.avatar) return; // Already initialized

    const avatarProfile = this.profile.avatar;

    try {
      this.avatarRig = await avatarLibrary.createInstance(
        avatarProfile.id,
        {
          clothing: this.profile.clothing,
        }
      );

      if (this.avatarRig) {
        this.rig = {
          root: this.avatarRig.root,
          kind: 'glb',
          mixer: this.avatarRig.mixer,
        };

        this.animationController = new AvatarAnimationController(this.avatarRig);
        this.animator = new AdvancedAnimator(this);

        // Position avatar in scene
        this.rig.root.position.copy(this.position);
        this.rig.root.rotation.y = this.yaw;

        return true;
      }
    } catch (error) {
      console.warn('Failed to initialize photorealistic avatar:', error);
      return false;
    }
  }

  /**
   * Generate randomized behavior schedule.
   */
  _generateBehaviorSchedule() {
    const schedule = [];
    let time = 0;

    // Create a 10-minute schedule with varying behaviors
    while (time < 600) {
      const behavior = BEHAVIOR_SCHEDULE[Math.floor(Math.random() * BEHAVIOR_SCHEDULE.length)];
      const duration = behavior.minDuration + Math.random() * (behavior.maxDuration - behavior.minDuration);

      schedule.push({
        startTime: time,
        endTime: time + duration,
        behavior: behavior.state,
        gaze: null,
      });

      time += duration;
    }

    return schedule;
  }

  /**
   * Update visitor logic every frame.
   */
  update(dt, context = {}) {
    if (this.paused) return;

    // Update behavior schedule
    this.behaviorTimer += dt;
    this._updateBehaviorSchedule();

    // Update animation system
    if (this.animationController) {
      this.animationController.update(dt);
    }

    if (this.animator) {
      this.animator.update(dt, this.currentBehavior, context);
    }

    // Update position and movement
    this._updateMovement(dt, context);

    // Update gaze direction
    this._updateGaze(dt, context);

    // Apply transforms
    if (this.rig?.root) {
      this.rig.root.position.copy(this.position);
      this.rig.root.rotation.y = this.yaw;

      // Head tracking for realistic gaze
      if (this.animator?.visitor?.rig?.headPivot) {
        this.animator.visitor.rig.headPivot.rotation.y = this.headYaw;
        this.animator.visitor.rig.headPivot.rotation.x = this.headPitch;
      }
    }

    // Update avatar mixer
    if (this.rig?.mixer) {
      this.rig.mixer.update(dt);
    }
  }

  /**
   * Update behavior based on schedule.
   */
  _updateBehaviorSchedule() {
    const currentEntry = this.behaviorSchedule[this.scheduleIndex];
    if (!currentEntry) return;

    // Check if we should transition to next behavior
    if (this.behaviorTimer >= currentEntry.endTime) {
      this.scheduleIndex = (this.scheduleIndex + 1) % this.behaviorSchedule.length;
      const nextEntry = this.behaviorSchedule[this.scheduleIndex];

      this.currentBehavior = nextEntry.behavior;
      this.behaviorTimer = nextEntry.startTime;

      // Play corresponding animation
      this._playAnimationForBehavior(this.currentBehavior);
    }
  }

  /**
   * Play animation corresponding to current behavior.
   */
  _playAnimationForBehavior(behavior) {
    if (!this.animationController) return;

    const animationMap = {
      [VisitorBehaviors.WALK]: 'Walk_Relaxed',
      [VisitorBehaviors.IDLE]: 'Idle_Standing',
      [VisitorBehaviors.INSPECT_CLOSE]: 'Idle_Standing', // Modified by animator
      [VisitorBehaviors.SITTING]: 'Sit',
      [VisitorBehaviors.CONTEMPLATING]: 'Idle_Standing', // Modified by animator
      [VisitorBehaviors.GESTURING]: 'Gesture',
    };

    const animation = animationMap[behavior];
    if (animation) {
      this.animationController.playAnimation(animation);
    }
  }

  /**
   * Update visitor movement along route.
   */
  _updateMovement(dt, context = {}) {
    if (this.currentBehavior === VisitorBehaviors.SITTING) {
      this.velocity.set(0, 0, 0);
      return;
    }

    if (this.route.length === 0) return;

    const target = this.route[this.waypoint];
    const dx = target.x - this.position.x;
    const dz = target.z - this.position.z;
    const distance = Math.hypot(dx, dz);

    // If arrived at waypoint
    if (distance < 0.3) {
      this.waypoint = (this.waypoint + this.direction + this.route.length) % this.route.length;
      return;
    }

    // Move towards waypoint
    if (this.currentBehavior === VisitorBehaviors.WALK) {
      const desired = Math.atan2(dx, dz);
      const delta = this._wrapAngle(desired - this.yaw);
      const turnSpeed = 2.5; // rad/s

      this.yaw += clamp(delta, -turnSpeed * dt, turnSpeed * dt);

      const moveSpeed = this.speed;
      this.position.x += Math.sin(this.yaw) * moveSpeed * dt;
      this.position.z += Math.cos(this.yaw) * moveSpeed * dt;
    }
  }

  /**
   * Update visitor gaze towards artwork or player.
   */
  _updateGaze(dt, context = {}) {
    let gazeTarget = null;

    // Determine gaze target based on behavior
    if (this.currentBehavior === VisitorBehaviors.INSPECT_CLOSE ||
        this.currentBehavior === VisitorBehaviors.INSPECT_FAR) {
      gazeTarget = this.gazeTarget || [0, 1.6, 0];
    } else if (this.currentBehavior === VisitorBehaviors.WALK) {
      // Look ahead while walking
      gazeTarget = [
        this.position.x + Math.sin(this.yaw) * 2,
        1.6,
        this.position.z + Math.cos(this.yaw) * 2,
      ];
    }

    if (gazeTarget) {
      const dx = gazeTarget[0] - this.position.x;
      const dz = gazeTarget[2] - this.position.z;
      const dy = (gazeTarget[1] || 1.6) - 1.55;

      const desiredYaw = clamp(
        this._wrapAngle(Math.atan2(dx, dz) - this.yaw),
        -1.05,
        1.05
      );
      const desiredPitch = clamp(Math.atan2(dy, Math.hypot(dx, dz)), -0.42, 0.42);

      this.headYaw = lerp(this.headYaw, desiredYaw, Math.min(1, dt * 3.2));
      this.headPitch = lerp(this.headPitch, desiredPitch, Math.min(1, dt * 3.2));
    }
  }

  /**
   * Wrap angle to [-PI, PI].
   */
  _wrapAngle(angle) {
    return Math.atan2(Math.sin(angle), Math.cos(angle));
  }

  /**
   * Set pause state.
   */
  setPaused(paused) {
    this.paused = paused;
    if (this.animationController) {
      if (paused) {
        this.animationController.stop();
      }
    }
  }

  /**
   * Dispose resources.
   */
  dispose() {
    if (this.rig?.mixer) {
      this.rig.mixer.stopAllAction();
    }
    if (this.rig?.root?.parent) {
      this.rig.root.parent.remove(this.rig.root);
    }
  }
}

/**
 * Manager for all realistic visitors in a scene.
 */
export class RealisticVisitorManager {
  constructor(scene, avatarLibrary, options = {}) {
    this.scene = scene;
    this.avatarLibrary = avatarLibrary;
    this.visitors = [];
    this.maxVisitors = options.maxVisitors || 6;
    this.quality = options.quality || 'medium';
  }

  /**
   * Add a new visitor to the scene.
   */
  async addVisitor(options = {}) {
    if (this.visitors.length >= this.maxVisitors) {
      return null;
    }

    const visitor = new RealisticVisitor(options);

    // Initialize avatar
    const success = await visitor.initializeAvatar(this.avatarLibrary);
    if (!success) {
      visitor.dispose();
      return null;
    }

    // Add to scene
    if (visitor.rig?.root) {
      this.scene.add(visitor.rig.root);
    }

    this.visitors.push(visitor);
    return visitor;
  }

  /**
   * Update all visitors.
   */
  update(dt, context = {}) {
    for (const visitor of this.visitors) {
      visitor.update(dt, context);
    }
  }

  /**
   * Dispose all visitors.
   */
  dispose() {
    for (const visitor of this.visitors) {
      visitor.dispose();
    }
    this.visitors = [];
  }
}
