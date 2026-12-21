/**
 * Unified Exhibitions System - Main Entry Point
 * 
 * This module initializes and manages all VE-03 exhibitions with:
 * - Automatic visitor creation for all exhibitions
 * - Unified avatar loading and management
 * - Configuration-driven behavior
 * - Fallback to procedural figures
 * - Device-aware quality scaling
 */

import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { UnifiedVisitorSystem } from './unified-visitor-system.js';
import EXHIBITIONS_CONFIG, { getExhibitionConfig } from './exhibitions-config.js';

/**
 * Global exhibitions manager (singleton).
 */
class ExhibitionsManager {
  constructor() {
    this.initialized = false;
    this.visitorSystem = null;
    this.exhibitions = new Map();
    this.gltfLoader = new GLTFLoader();
    this.config = EXHIBITIONS_CONFIG;
  }

  /**
   * Initialize the system once.
   */
  async initialize(scene, options = {}) {
    if (this.initialized) {
      return this.visitorSystem;
    }

    console.log('🎭 Initializing Unified Exhibitions System...');

    // Merge custom config
    if (options.config) {
      this.config = { ...this.config, ...options.config };
    }

    // Create visitor system
    this.visitorSystem = new UnifiedVisitorSystem(
      scene,
      this.gltfLoader,
      {
        quality: options.quality || this.config.quality.tier,
      }
    );

    // Initialize visitor system
    await this.visitorSystem.initialize();

    this.initialized = true;
    console.log('✅ Exhibitions System initialized');

    return this.visitorSystem;
  }

  /**
   * Register an exhibition and add visitors automatically.
   */
  async registerExhibition(scene, exhibitionCode, hallData, options = {}) {
    if (!this.initialized) {
      throw new Error('System not initialized. Call initialize() first.');
    }

    console.log(`📍 Registering exhibition: ${exhibitionCode}`);

    // Get exhibition config
    const config = getExhibitionConfig(exhibitionCode);
    const template = config.exhibitionTemplate;

    // Extract visitor route from hall metadata
    const route = this._extractRoute(hallData);
    if (!route || route.length === 0) {
      console.warn(`No visitor route found for ${exhibitionCode}`);
      return [];
    }

    // Calculate visitor count
    let visitorCount = options.visitorCount;
    if (!visitorCount) {
      if (template.visitorCount === 'adaptive') {
        visitorCount = this.visitorSystem.tier.maxVisitors;
      } else if (template.visitorCount === 'low') {
        visitorCount = 2;
      } else {
        visitorCount = 4;
      }
    }

    // Add visitors
    const visitors = await this.visitorSystem.addVisitors(
      route,
      visitorCount
    );

    // Store exhibition info
    this.exhibitions.set(exhibitionCode, {
      scene,
      hallData,
      route,
      visitors,
      config: template,
      createdAt: Date.now(),
    });

    console.log(
      `✅ Exhibition registered: ${exhibitionCode} with ${visitors.length} visitors`
    );

    return visitors;
  }

  /**
   * Extract visitor route from hall metadata.
   */
  _extractRoute(hallData) {
    // Try multiple possible locations for route
    const possibilities = [
      hallData?.metadata?.visitor_route,
      hallData?.visitor_route,
      hallData?.metadata?.route,
      hallData?.route,
      hallData?.waypoints,
      hallData?.metadata?.waypoints,
    ];

    for (const route of possibilities) {
      if (Array.isArray(route) && route.length > 0) {
        // Convert to THREE.Vector3-compatible objects
        return route.map((point) => ({
          x: point.x || point[0] || 0,
          z: point.z || point[2] || 0,
          y: point.y || point[1] || 0,
        }));
      }
    }

    return [];
  }

  /**
   * Get exhibition info.
   */
  getExhibition(exhibitionCode) {
    return this.exhibitions.get(exhibitionCode);
  }

  /**
   * Update all exhibitions.
   */
  update(dt) {
    if (this.visitorSystem) {
      this.visitorSystem.update(dt);
    }
  }

  /**
   * Remove all visitors from an exhibition.
   */
  clearExhibition(exhibitionCode) {
    const exhibition = this.exhibitions.get(exhibitionCode);
    if (exhibition) {
      for (const visitor of exhibition.visitors) {
        visitor.dispose();
      }
      exhibition.visitors = [];
      this.visitorSystem.visitors = this.visitorSystem.visitors.filter(
        (v) => !exhibition.visitors.includes(v)
      );
    }
  }

  /**
   * Get system statistics.
   */
  getStats() {
    return {
      initialized: this.initialized,
      exhibitionsCount: this.exhibitions.size,
      totalVisitors: this.visitorSystem?.visitors.length || 0,
      quality: this.visitorSystem?.quality || 'unknown',
      ...this.visitorSystem?.getStats(),
    };
  }

  /**
   * Dispose all resources.
   */
  dispose() {
    for (const exhibition of this.exhibitions.values()) {
      this.clearExhibition(exhibition.code);
    }
    this.exhibitions.clear();

    if (this.visitorSystem) {
      this.visitorSystem.dispose();
    }

    this.initialized = false;
  }
}

// Global singleton
let exhibitionsManager = null;

/**
 * Get or create the global exhibitions manager.
 */
export function getExhibitionsManager() {
  if (!exhibitionsManager) {
    exhibitionsManager = new ExhibitionsManager();
  }
  return exhibitionsManager;
}

/**
 * Quick setup function (recommended way to use).
 */
export async function setupExhibitions(scene, exhibitionCode, hallData, options = {}) {
  const manager = getExhibitionsManager();

  // Initialize if not already done
  if (!manager.initialized) {
    await manager.initialize(scene, options);
  }

  // Register exhibition
  return await manager.registerExhibition(scene, exhibitionCode, hallData, options);
}

export default getExhibitionsManager();
