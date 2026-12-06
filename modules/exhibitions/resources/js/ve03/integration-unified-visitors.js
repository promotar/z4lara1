/**
 * Integration module for unified visitor system in Ve03PublicViewer
 * 
 * This module provides a simple hook for adding unified visitors
 * to any VE-03 exhibition without modifying core viewer code.
 * 
 * Usage:
 *   const visitors = await integrateUnifiedVisitors(viewer, scene);
 */

import { setupExhibitions } from './exhibitions-unified.js';

/**
 * Integrate unified visitors into an exhibition viewer.
 * 
 * @param {Ve03PublicViewer} viewer - The exhibition viewer instance
 * @param {THREE.Scene} scene - The Three.js scene
 * @param {string} exhibitionCode - Code like 'aurora-grand-salon-50'
 * @param {Object} options - Configuration overrides
 * @returns {Promise<Array>} Array of visitor objects
 */
export async function integrateUnifiedVisitors(
  viewer,
  scene,
  exhibitionCode = 'exhibition',
  options = {}
) {
  try {
    console.log(`🎭 Integrating unified visitors for: ${exhibitionCode}`);

    // Extract hall data from viewer's manifest
    const hallData = viewer.manifest || {};

    // Setup exhibitions with unified visitor system
    const visitors = await setupExhibitions(scene, exhibitionCode, hallData, {
      quality: options.quality || viewer.quality?.level || 'medium',
      config: options.config,
    });

    console.log(`✅ Integrated ${visitors.length} visitors`);

    // Store reference on viewer for lifecycle management
    viewer._unifiedVisitors = visitors;
    viewer._visitorSystem = setupExhibitions;

    return visitors;
  } catch (error) {
    console.error('Failed to integrate unified visitors:', error);
    return [];
  }
}

/**
 * Update visitors during viewer's animation loop.
 * Call this in the viewer's render/update loop.
 * 
 * @param {Ve03PublicViewer} viewer - The viewer instance
 * @param {number} deltaTime - Time since last frame (seconds)
 */
export function updateUnifiedVisitors(viewer, deltaTime) {
  if (!viewer._unifiedVisitors || viewer._unifiedVisitors.length === 0) {
    return;
  }

  // Update all visitors
  for (const visitor of viewer._unifiedVisitors) {
    if (typeof visitor.update === 'function') {
      visitor.update(deltaTime);
    }
  }
}

/**
 * Cleanup visitors when viewer is disposed.
 * Call this in the viewer's disposal method.
 * 
 * @param {Ve03PublicViewer} viewer - The viewer instance
 */
export function disposeUnifiedVisitors(viewer) {
  if (!viewer._unifiedVisitors) {
    return;
  }

  for (const visitor of viewer._unifiedVisitors) {
    if (typeof visitor.dispose === 'function') {
      visitor.dispose();
    }
  }

  viewer._unifiedVisitors = [];
  viewer._visitorSystem = null;
}

/**
 * Get statistics about current visitors.
 * 
 * @param {Ve03PublicViewer} viewer - The viewer instance
 * @returns {Object} Statistics object
 */
export function getVisitorStats(viewer) {
  if (!viewer._unifiedVisitors) {
    return {
      count: 0,
      quality: 'unknown',
      memory: 0,
    };
  }

  return {
    count: viewer._unifiedVisitors.length,
    quality: viewer.quality?.level || 'unknown',
    memory: viewer._unifiedVisitors.length * 15, // ~15MB per visitor
  };
}

/**
 * Automatic integration hook.
 * Add this to your viewer initialization:
 * 
 *   if (window.Ve03UnifiedVisitors?.auto) {
 *     await Ve03UnifiedVisitors.auto(viewer, scene);
 *   }
 */
export const autoIntegration = {
  async integrate(viewer, scene) {
    return integrateUnifiedVisitors(viewer, scene);
  },

  update(viewer, dt) {
    updateUnifiedVisitors(viewer, dt);
  },

  dispose(viewer) {
    disposeUnifiedVisitors(viewer);
  },
};

/**
 * Global export for inline scripts.
 */
if (typeof window !== 'undefined') {
  window.Ve03UnifiedVisitors = {
    integrate: integrateUnifiedVisitors,
    update: updateUnifiedVisitors,
    dispose: disposeUnifiedVisitors,
    getStats: getVisitorStats,
    auto: autoIntegration,
  };
}

export default {
  integrateUnifiedVisitors,
  updateUnifiedVisitors,
  disposeUnifiedVisitors,
  getVisitorStats,
  autoIntegration,
};
