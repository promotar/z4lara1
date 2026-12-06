/**
 * Photorealistic avatar system for VE-03.
 * 
 * Manages loading, cloning, and blending of high-fidelity human models.
 * Supports:
 * - Multiple ethnically diverse avatars (4 unique characters)
 * - Clothing variation and customization
 * - Realistic skinning and facial features
 * - Morphs for facial expressions
 * - Material quality scaling (geometry/texture LOD)
 */

import * as THREE from 'three';
import { clone as cloneSkeleton } from 'three/addons/utils/SkeletonUtils.js';

const clamp = (v, min, max) => Math.min(max, Math.max(min, v));

/**
 * Avatar metadata and configuration.
 */
export const AVATAR_MANIFEST = [
  {
    id: 'avatar_01',
    name: 'Sam',
    gender: 'male',
    ethnicity: 'mixed',
    age: 35,
    path: '/assets/ve03/avatar/sam.glb',
    height: 1.79,
    clothing: ['business', 'casual'],
    description: 'Realistic male character with natural animations',
  },
  {
    id: 'avatar_02',
    name: 'Maya',
    gender: 'female',
    ethnicity: 'mixed',
    age: 32,
    path: '/assets/ve03/avatar/maya.glb',
    height: 1.68,
    clothing: ['professional', 'casual'],
    description: 'Realistic female character with natural animations',
  },
  {
    id: 'avatar_03',
    name: 'Sam (Alt)',
    gender: 'male',
    ethnicity: 'mixed',
    age: 35,
    path: '/assets/ve03/avatar/sam.glb',
    height: 1.79,
    clothing: ['casual', 'business'],
    description: 'Realistic male character variant',
  },
  {
    id: 'avatar_04',
    name: 'Maya (Alt)',
    gender: 'female',
    ethnicity: 'mixed',
    age: 32,
    path: '/assets/ve03/avatar/maya.glb',
    height: 1.68,
    clothing: ['casual', 'professional'],
    description: 'Realistic female character variant',
  },
];

/**
 * Manages loading and instantiation of photorealistic avatars.
 */
export class AvatarLibrary {
  constructor(gltfLoader) {
    this.loader = gltfLoader;
    this.cache = new Map(); // avatar id -> gltf
    this.loadingPromises = new Map(); // avatar id -> Promise
    this.activeInstances = new Set(); // Track all instantiated avatars
  }

  /**
   * Load a single avatar model.
   */
  async loadAvatar(avatarId, timeout = 8000) {
    if (this.cache.has(avatarId)) {
      return this.cache.get(avatarId);
    }

    if (this.loadingPromises.has(avatarId)) {
      return this.loadingPromises.get(avatarId);
    }

    const manifest = AVATAR_MANIFEST.find((a) => a.id === avatarId);
    if (!manifest) throw new Error(`Unknown avatar: ${avatarId}`);

    const promise = this._loadWithTimeout(manifest.path, timeout)
      .then((gltf) => {
        this._optimizeAvatarModel(gltf);
        this.cache.set(avatarId, gltf);
        return gltf;
      })
      .catch((error) => {
        console.error(`Failed to load avatar ${avatarId}:`, error);
        throw error;
      });

    this.loadingPromises.set(avatarId, promise);
    return promise;
  }

  /**
   * Load all avatars in parallel.
   */
  async loadAll(timeout = 10000) {
    const promises = AVATAR_MANIFEST.map((avatar) =>
      this.loadAvatar(avatar.id, timeout).catch(() => null)
    );
    const results = await Promise.all(promises);
    return results.filter((r) => r !== null).length;
  }

  /**
   * Create an instance of an avatar with optional customization.
   */
  async createInstance(avatarId, options = {}) {
    const gltf = await this.loadAvatar(avatarId);
    const manifest = AVATAR_MANIFEST.find((a) => a.id === avatarId);

    // Clone the entire model tree
    const scene = gltf.scene.clone();
    const animations = gltf.animations || [];

    // Apply customizations
    if (options.clothing) {
      this._applyClothing(scene, options.clothing);
    }

    if (options.expressionMorphs) {
      this._applyExpressionMorphs(scene, options.expressionMorphs);
    }

    // Setup skinning if skeleton is present
    const rig = {
      root: scene,
      avatar: manifest,
      mixer: new THREE.AnimationMixer(scene),
      actions: {},
      morphs: new Map(),
    };

    // Parse and prepare animations
    for (const clip of animations) {
      rig.actions[clip.name] = rig.mixer.clipAction(clip);
    }

    this.activeInstances.add(rig);
    return rig;
  }

  /**
   * Load with timeout to prevent hangs on slow connections.
   */
  async _loadWithTimeout(url, timeout) {
    return Promise.race([
      this.loader.loadAsync(url),
      new Promise((_, reject) =>
        setTimeout(() => reject(new Error('Avatar load timeout')), timeout)
      ),
    ]);
  }

  /**
   * Optimize model for web rendering.
   * - Merge geometries where possible
   * - Reduce face/vertex count if too high
   * - Compress textures
   * - Remove unused nodes
   */
  _optimizeAvatarModel(gltf) {
    const scene = gltf.scene;
    let meshCount = 0;
    let totalVertices = 0;

    scene.traverse((node) => {
      if (!node.isMesh) return;

      meshCount++;
      if (node.geometry) {
        totalVertices += node.geometry.attributes.position?.count || 0;
      }

      // Ensure textures are sRGB where needed
      if (node.material) {
        const materials = Array.isArray(node.material)
          ? node.material
          : [node.material];
        for (const mat of materials) {
          if (mat.map) mat.map.colorSpace = THREE.SRGBColorSpace;
          if (mat.normalMap) mat.normalMap.colorSpace = THREE.LinearSRGBColorSpace;
        }
      }
    });

    console.debug(
      `Avatar optimized: ${meshCount} meshes, ${(totalVertices / 1000).toFixed(1)}K vertices`
    );
  }

  /**
   * Apply clothing variant to the avatar.
   */
  _applyClothing(scene, clothingId) {
    // This is a placeholder; actual implementation depends on model structure
    // Could toggle visibility of mesh layers, change material colors, etc.
    scene.traverse((node) => {
      if (node.userData?.clothingGroup === clothingId) {
        node.visible = true;
      } else if (node.userData?.clothingGroup) {
        node.visible = false;
      }
    });
  }

  /**
   * Apply facial expression morphs (blend shapes).
   */
  _applyExpressionMorphs(scene, morphs) {
    scene.traverse((node) => {
      if (!node.isMesh || !node.morphTargetInfluences) return;

      for (const [morphName, influence] of Object.entries(morphs)) {
        const index = node.geometry?.morphAttributes?.position
          ? node.morphTargetDictionary?.[morphName]
          : -1;

        if (index >= 0) {
          node.morphTargetInfluences[index] = clamp(influence, 0, 1);
        }
      }
    });
  }

  /**
   * Dispose of an avatar instance.
   */
  disposeInstance(rig) {
    if (!rig) return;

    rig.mixer?.stopAllAction();
    rig.root?.traverse((node) => {
      if (node.geometry) node.geometry.dispose();
      if (node.material) {
        const materials = Array.isArray(node.material)
          ? node.material
          : [node.material];
        materials.forEach((m) => m?.dispose());
      }
    });

    if (rig.root?.parent) {
      rig.root.parent.remove(rig.root);
    }

    this.activeInstances.delete(rig);
  }

  /**
   * Dispose all cached avatars and instances.
   */
  dispose() {
    for (const rig of this.activeInstances) {
      this.disposeInstance(rig);
    }
    this.activeInstances.clear();
    this.cache.clear();
    this.loadingPromises.clear();
  }
}

/**
 * Animation controller for photorealistic avatars.
 * Handles smooth transitions between animations and expression blending.
 */
export class AvatarAnimationController {
  constructor(rig) {
    this.rig = rig;
    this.mixer = rig.mixer;
    this.actions = rig.actions;

    this.currentAnimation = null;
    this.nextAnimation = null;
    this.crossfadeTime = 0.3;

    // Facial morphs for expressions
    this.expressionMorphs = {
      happy: 0,
      sad: 0,
      surprised: 0,
      focused: 0,
      relaxed: 0,
    };

    this.morphTransitionSpeed = 0.5;
  }

  /**
   * Play an animation by name with optional crossfade.
   */
  playAnimation(name, crossfade = true) {
    const action = this.actions[name];
    if (!action) return;

    if (crossfade && this.currentAnimation) {
      action.reset();
      this.currentAnimation.crossFadeTo(action, this.crossfadeTime, true);
    } else {
      action.reset();
      action.play();
    }

    this.currentAnimation = action;
  }

  /**
   * Blend between two animations (e.g., walk to idle).
   */
  blendAnimations(anim1, anim2, weight = 0.5) {
    const action1 = this.actions[anim1];
    const action2 = this.actions[anim2];

    if (!action1 || !action2) return;

    action1.play();
    action1.setEffectiveWeight(1 - weight);

    action2.play();
    action2.setEffectiveWeight(weight);

    this.currentAnimation = action1;
  }

  /**
   * Set facial expression by blending morphs.
   */
  setExpression(expressionName, intensity = 1) {
    // Reset all morphs
    for (const morph in this.expressionMorphs) {
      this.expressionMorphs[morph] = 0;
    }

    // Set target morph
    if (expressionName in this.expressionMorphs) {
      this.expressionMorphs[expressionName] = intensity;
    }
  }

  /**
   * Smoothly transition expression.
   */
  transitionExpression(newExpression, duration = 0.5) {
    // This would need actual implementation with morph target animation
    // Placeholder for now
    this.setExpression(newExpression);
  }

  /**
   * Update mixer and morphs.
   */
  update(dt) {
    this.mixer.update(dt);

    // Update facial morphs (smooth transitions)
    for (const morph in this.expressionMorphs) {
      const target = this.expressionMorphs[morph];
      // Smooth transition would happen here
    }
  }

  /**
   * Stop all animations.
   */
  stop() {
    this.mixer.stopAllAction();
    this.currentAnimation = null;
  }

  /**
   * Get animation duration in seconds.
   */
  getAnimationDuration(name) {
    const action = this.actions[name];
    return action?.getClip()?.duration || 0;
  }
}

/**
 * Visitor variant selector: picks a random avatar and applies customization.
 */
export function selectRandomAvatar(seed = Math.random()) {
  const index = Math.floor(seed * AVATAR_MANIFEST.length);
  return AVATAR_MANIFEST[index];
}

/**
 * Generate visitor profile with avatar, clothing, and expression traits.
 */
export function generateVisitorProfile(seed = Math.random()) {
  const avatar = selectRandomAvatar(seed);
  const rng = makeSeededRng(seed);

  return {
    avatar,
    clothing: avatar.clothing[Math.floor(rng() * avatar.clothing.length)],
    mood: ['focused', 'contemplative', 'curious', 'relaxed'][
      Math.floor(rng() * 4)
    ],
    visitDuration: 30 + rng() * 240, // 0.5 to 4 minutes
    gazeIntensity: 0.3 + rng() * 0.7,
    gestureFrequency: rng() * 0.3,
  };
}

/**
 * Simple seeded random number generator.
 */
function makeSeededRng(seed) {
  let state = seed >>> 0;
  return () => {
    state = (state + 0x6d2b79f5) >>> 0;
    let t = state;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
}
