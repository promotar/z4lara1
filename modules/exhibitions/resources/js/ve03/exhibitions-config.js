/**
 * Global configuration for all VE-03 exhibitions.
 * 
 * This config file is loaded once and shared across all exhibitions,
 * enabling visitor persistence and unified behavior management.
 */

export const EXHIBITIONS_CONFIG = {
  // ============ GLOBAL SETTINGS ============
  
  // Available avatars (photorealistic characters)
  avatars: {
    enabled: true,
    preload: true,
    timeout: 15000, // ms
    fallbackToProcedu oral: true,
    
    // Avatar definitions (using available realistic models)
    models: [
      {
        id: 'avatar_01',
        name: 'Character 1',
        gender: 'male',
        ethnicity: 'mixed',
        path: '/assets/ve03/avatar/sam.glb',
      },
      {
        id: 'avatar_02',
        name: 'Character 2',
        gender: 'female',
        ethnicity: 'mixed',
        path: '/assets/ve03/avatar/maya.glb',
      },
      {
        id: 'avatar_03',
        name: 'Character 1 (Variant)',
        gender: 'male',
        ethnicity: 'mixed',
        path: '/assets/ve03/avatar/sam.glb',
      },
      {
        id: 'avatar_04',
        name: 'Character 2 (Variant)',
        gender: 'female',
        ethnicity: 'mixed',
        path: '/assets/ve03/avatar/maya.glb',
      },
    ],
  },

  // ============ EXHIBITION TEMPLATES ============
  
  // Exhibition behavior templates (can be extended)
  exhibitionTypes: {
    'grand-salon': {
      visitorCount: 'adaptive', // auto-adjust based on device
      behaviorProfile: 'contemplative',
      sittingAreas: true,
      allowGestures: true,
    },
    'gallery': {
      visitorCount: 'adaptive',
      behaviorProfile: 'casual',
      sittingAreas: false,
      allowGestures: true,
    },
    'chamber': {
      visitorCount: 'low',
      behaviorProfile: 'formal',
      sittingAreas: false,
      allowGestures: false,
    },
    'custom': {
      visitorCount: 'adaptive',
      behaviorProfile: 'mixed',
      sittingAreas: true,
      allowGestures: true,
    },
  },

  // ============ QUALITY SETTINGS ============
  
  quality: {
    // Auto-detect device capabilities
    autoDetect: true,
    
    // Manual override (use 'auto' for auto-detect)
    tier: 'auto', // 'low', 'medium', 'high', 'auto'
    
    // Quality tiers (device-based)
    tiers: {
      low: {
        maxVisitors: 2,
        textureSize: 512,
        textureFormat: 'png',
        geometryLOD: 0.5,
        avatarLoadTimeout: 5000,
      },
      medium: {
        maxVisitors: 4,
        textureSize: 1024,
        textureFormat: 'basis',
        geometryLOD: 0.8,
        avatarLoadTimeout: 10000,
      },
      high: {
        maxVisitors: 6,
        textureSize: 2048,
        textureFormat: 'ktx2',
        geometryLOD: 1.0,
        avatarLoadTimeout: 15000,
      },
    },
  },

  // ============ VISITOR BEHAVIOR ============
  
  visitors: {
    // Realistic behavior scheduling
    behaviors: {
      walk: { weight: 0.25, duration: [2, 6] },
      idle: { weight: 0.20, duration: [1, 3] },
      inspect_close: { weight: 0.20, duration: [3, 8] },
      inspect_far: { weight: 0.15, duration: [2, 5] },
      sitting: { weight: 0.12, duration: [5, 15] },
      contemplating: { weight: 0.05, duration: [2, 5] },
      gesturing: { weight: 0.03, duration: [1, 3] },
    },

    // Breathing and micro-movements
    animation: {
      breathingCycle: 3.0, // seconds
      weightShiftCycle: 4.0, // seconds
      headMovementRange: 0.3, // radians
      armSwing: 0.42, // magnitude
    },

    // AI and pathfinding
    ai: {
      pathRecalculateInterval: 10, // seconds
      collisionAvoidanceRange: 1.0, // meters
      collisionAvoidanceForce: 0.5, // strength
      gazeTrackingSmoothing: 3.2, // speed factor
    },

    // Clothing variations
    clothing: {
      enabled: true,
      variations: [
        'formal_business',
        'casual_polo',
        'casual_tshirt',
        'formal_dress',
        'casual_denim',
        'cultural_traditional',
      ],
    },
  },

  // ============ PERFORMANCE ============
  
  performance: {
    // Frustum culling
    frustumCulling: true,
    
    // Visitor culling (remove far visitors)
    visitorCulling: {
      enabled: true,
      range: 50, // meters
      checkInterval: 0.5, // seconds
    },

    // Mesh LOD
    meshLOD: {
      enabled: true,
      levels: 3,
    },

    // Texture LOD
    textureLOD: {
      enabled: true,
      mipmap: true,
    },

    // Animation optimization
    animation: {
      // Skip animation frames on mobile
      frameSkip: { low: 2, medium: 1, high: 0 },
      // Reduce animation samples
      boneLimit: { low: 20, medium: 50, high: 65 },
    },

    // Memory management
    memory: {
      // Max memory for avatars (MB)
      maxAvatarMemory: { low: 50, medium: 150, high: 300 },
      // Garbage collection interval (seconds)
      gcInterval: 30,
    },
  },

  // ============ NETWORKING ============
  
  sync: {
    // Multi-player sync (future feature)
    enabled: false,
    
    // Visitor state broadcast
    broadcastInterval: 1.0, // seconds
    
    // State compression
    compression: {
      enabled: true,
      quantization: 8, // bits for position
    },
  },

  // ============ LOGGING & DEBUG ============
  
  debug: {
    // Console logging level
    logLevel: 'warn', // 'debug', 'info', 'warn', 'error'
    
    // Show performance stats
    showStats: false,
    
    // Show visitor bounds
    showBounds: false,
    
    // Show pathfinding
    showPaths: false,
    
    // Export visitor data
    exportStats: false,
  },

  // ============ EXTENSIONS ============
  
  // Plugin extensions (loaded dynamically)
  extensions: {
    enabled: false,
    directory: '/assets/ve03/extensions/',
    autoLoad: [],
  },
};

/**
 * Get configuration for a specific exhibition.
 */
export function getExhibitionConfig(exhibitionCode = 'custom') {
  const template = EXHIBITIONS_CONFIG.exhibitionTypes[exhibitionCode] ||
                   EXHIBITIONS_CONFIG.exhibitionTypes.custom;

  return {
    ...EXHIBITIONS_CONFIG,
    exhibitionType: exhibitionCode,
    exhibitionTemplate: template,
  };
}

/**
 * Merge custom config with defaults.
 */
export function mergeConfig(custom = {}) {
  const merge = (target, source) => {
    const result = { ...target };
    for (const key in source) {
      if (typeof source[key] === 'object' && !Array.isArray(source[key])) {
        result[key] = merge(target[key] || {}, source[key]);
      } else {
        result[key] = source[key];
      }
    }
    return result;
  };

  return merge(EXHIBITIONS_CONFIG, custom);
}

export default EXHIBITIONS_CONFIG;
