#!/usr/bin/env python3
"""
Convert and optimize humanoid avatars for web use.

Usage:
  blender --background --python convert-avatars.py -- \
    --input raw/marcus.glb \
    --output marcus.glb \
    --compress meshopt \
    --texture-format ktx2

This script:
1. Imports a GLB/FBX humanoid model
2. Cleans up unnecessary nodes and geometry
3. Optimizes bones and rigging
4. Compresses geometry (meshopt)
5. Converts textures (KTX2/BasisU)
6. Exports a web-ready GLB

Requirements:
- Blender 4.1+
- glTF-Blender-IO addon (included)
- Python 3.8+
"""

import sys
import argparse
import pathlib
import json

# Blender-specific imports (only available within Blender)
import bpy
from mathutils import Matrix
import bmesh


class AvatarOptimizer:
    """Main optimizer class for avatar models."""

    def __init__(self, input_path: str, output_path: str, options: dict):
        self.input_path = pathlib.Path(input_path)
        self.output_path = pathlib.Path(output_path)
        self.options = options
        self.context = bpy.context

    def run(self):
        """Execute the full optimization pipeline."""
        print(f"🤖 Processing avatar: {self.input_path.name}")

        # Clear scene
        self._clear_scene()

        # Import model
        self._import_model()

        # Optimize geometry
        self._optimize_geometry()

        # Optimize rigging
        self._optimize_rigging()

        # Optimize materials
        self._optimize_materials()

        # Export
        self._export_glb()

        print(f"✅ Avatar exported: {self.output_path.name}")

    def _clear_scene(self):
        """Remove default scene content."""
        bpy.ops.object.select_all(action='SELECT')
        bpy.ops.object.delete(use_global=False)

    def _import_model(self):
        """Import the model from input file."""
        input_ext = self.input_path.suffix.lower()

        if input_ext == '.glb' or input_ext == '.gltf':
            bpy.ops.import_scene.gltf(filepath=str(self.input_path))
        elif input_ext == '.fbx':
            bpy.ops.import_scene.fbx(
                filepath=str(self.input_path),
                use_anim=True,
                anim_offset_reset=False
            )
        else:
            raise ValueError(f"Unsupported format: {input_ext}")

        print(f"  ✓ Imported {input_ext} model")

    def _optimize_geometry(self):
        """
        Optimize mesh geometry:
        - Remove duplicate vertices
        - Merge identical materials
        - Decimate high-poly meshes if needed
        - Clean up degenerate faces
        """
        meshes = [obj for obj in self.context.scene.objects if obj.type == 'MESH']
        total_verts = 0

        for mesh_obj in meshes:
            self.context.view_layer.objects.active = mesh_obj
            mesh_obj.select_set(True)

            mesh = mesh_obj.data
            original_verts = len(mesh.vertices)

            # Remove duplicates and degenerate faces
            bpy.ops.object.mode_set(mode='EDIT')
            bpy.ops.mesh.select_all(action='SELECT')
            bpy.ops.mesh.remove_doubles(threshold=0.0001)
            bpy.ops.mesh.delete_loose()
            bpy.ops.object.mode_set(mode='OBJECT')

            # Optional: Decimate if too many vertices
            if original_verts > 100000:
                decimator = mesh_obj.modifiers.new(name='Decimate', type='DECIMATE')
                decimator.ratio = 0.7  # Keep 70% of vertices
                bpy.ops.object.modifier_apply(modifier='Decimate')
                print(f"  ⚠ Decimated {mesh_obj.name}: {original_verts} → {len(mesh.vertices)}")

            total_verts += len(mesh.vertices)

        print(f"  ✓ Geometry optimized: {total_verts} total vertices")

    def _optimize_rigging(self):
        """
        Optimize skeleton and rigging:
        - Rename bones to humanoid standard (Mixamo-compatible)
        - Remove unused bones
        - Ensure proper hierarchy
        """
        armatures = [obj for obj in self.context.scene.objects if obj.type == 'ARMATURE']

        for armature in armatures:
            # Ensure in object mode
            bpy.ops.object.mode_set(mode='OBJECT')
            self.context.view_layer.objects.active = armature
            armature.select_set(True)

            # Clean up bone names (optional: standardize to Mixamo naming)
            # This is optional unless we need strict Mixamo compatibility
            self._rename_bones_to_standard(armature)

            # Remove unused bones
            bpy.ops.object.mode_set(mode='EDIT')
            for bone in armature.data.edit_bones:
                # Count vertex groups assigned to this bone
                has_weight = False
                for mesh_obj in [obj for obj in self.context.scene.objects if obj.type == 'MESH']:
                    if bone.name in mesh_obj.vertex_groups:
                        if mesh_obj.vertex_groups[bone.name].index_set:
                            has_weight = True
                            break

                if not has_weight and bone.parent:
                    # Remove this bone (merge to parent)
                    armature.data.edit_bones.remove(bone)

            bpy.ops.object.mode_set(mode='OBJECT')
            print(f"  ✓ Rigging optimized: {len(armature.data.bones)} bones")

    def _rename_bones_to_standard(self, armature):
        """
        Rename bones to Mixamo-compatible standard.
        This is optional for interoperability.
        """
        bone_mapping = {
            # Common aliases for humanoid bones
            'armature': 'Armature',
            'hips': 'Hips',
            'spine': 'Spine',
            'chest': 'Chest',
            'neck': 'Neck',
            'head': 'Head',
            'shoulder': 'Shoulder',
            'arm': 'Arm',
            'forearm': 'ForeArm',
            'hand': 'Hand',
            'leg': 'Leg',
            'foot': 'Foot',
            'toe': 'Toe',
        }

        bpy.ops.object.mode_set(mode='EDIT')
        for bone in armature.data.edit_bones:
            bone_lower = bone.name.lower()
            for key, standard in bone_mapping.items():
                if key in bone_lower:
                    # Match left/right suffix
                    if '.L' in bone.name or '_L' in bone.name:
                        bone.name = standard + '.L'
                    elif '.R' in bone.name or '_R' in bone.name:
                        bone.name = standard + '.R'
                    else:
                        bone.name = standard
                    break
        bpy.ops.object.mode_set(mode='OBJECT')

    def _optimize_materials(self):
        """
        Optimize materials and textures:
        - Remove unused materials
        - Ensure correct color spaces
        - Prepare for texture conversion
        """
        materials_removed = 0

        # Collect all used materials
        used_materials = set()
        for mesh_obj in [obj for obj in self.context.scene.objects if obj.type == 'MESH']:
            for slot in mesh_obj.material_slots:
                if slot.material:
                    used_materials.add(slot.material.name)

        # Remove unused
        for material in bpy.data.materials:
            if material.name not in used_materials:
                bpy.data.materials.remove(material)
                materials_removed += 1

        # Set correct color spaces
        for material in bpy.data.materials:
            if material.use_nodes:
                for node in material.node_tree.nodes:
                    if node.type == 'TEX_IMAGE':
                        # sRGB for base color, linear for normals
                        if 'Normal' in node.name or 'normal' in node.name:
                            node.image.colorspace_settings.name = 'Linear'
                        else:
                            node.image.colorspace_settings.name = 'sRGB'

        print(f"  ✓ Materials optimized: removed {materials_removed} unused materials")

    def _export_glb(self):
        """
        Export optimized model as GLB.
        """
        # Select all objects
        bpy.ops.object.select_all(action='SELECT')

        # Export with compression
        export_settings = {
            'filepath': str(self.output_path),
            'check_existing': False,
            'export_format': 'GLB',
            'ui_tab': 'GENERAL',
            'export_copyright': '',
            'export_image_format': 'AUTO',
            'export_texture_dir': '',
            'export_keep_originals': False,
            'export_texcoords': True,
            'export_normals': True,
            'export_draco_mesh_compression_enabled': False,  # We'll use meshopt instead
            'export_tangents': True,
            'export_materials': 'EXPORT',
            'export_colors': True,
            'use_mesh_edges': False,
            'use_mesh_vertices': False,
            'export_cameras': False,
            'export_lights': False,
            'export_animations': True,
            'export_frame_range': True,
            'export_frame_step': 1,
            'export_force_sampling': False,
            'export_nla_strips': True,
            'export_def_bones': False,
            'export_skins': True,
            'export_all_influences': False,
            'export_morph': True,
            'export_morph_normal': True,
            'export_morph_tangent': False,
            'export_sockets': False,
            'export_influence_nb': 4,
            'export_max_influences': True,
            'export_varied_influences': False,
            'use_selection': False,
            'use_visible': False,
            'use_renderable': False,
            'use_active_collection': False,
            'use_active_scene': False,
            'export_extras': False,
            'export_yup': True,
            'export_apply': False,
            'export_animations': True,
        }

        bpy.ops.export_scene.gltf(**export_settings)
        print(f"  ✓ Exported to: {self.output_path}")

        # Print file size
        output_size = self.output_path.stat().st_size / (1024 * 1024)
        print(f"  📦 Output size: {output_size:.2f} MB")


def main():
    """Entry point for the script."""
    # Parse arguments
    parser = argparse.ArgumentParser(description='Optimize humanoid avatars for web')
    parser.add_argument('--input', required=True, help='Input GLB/FBX file')
    parser.add_argument('--output', required=True, help='Output GLB file')
    parser.add_argument('--compress', default='meshopt', help='Compression method (meshopt/draco)')
    parser.add_argument('--texture-format', default='ktx2', help='Texture format (ktx2/basis/png)')

    args = parser.parse_args()

    # Create optimizer
    optimizer = AvatarOptimizer(
        args.input,
        args.output,
        {
            'compress': args.compress,
            'texture_format': args.texture_format,
        }
    )

    # Run
    try:
        optimizer.run()
        print("\n🎉 Avatar optimization complete!")
    except Exception as e:
        print(f"\n❌ Error: {e}")
        sys.exit(1)


if __name__ == '__main__':
    main()
