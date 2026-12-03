import wave,sys
from piper import PiperVoice
from piper.config import SynthesisConfig
v=PiperVoice.load('m.onnx')
lines={
'intro':"Your tech pack must include these six.",
'i1':"One. Flat sketches. Front and back.",
'i2':"Two. Dimensions and specs. Every size.",
'i3':"Three. Fabric details. Composition, weight, colour.",
'i4':"Four. Labels and markings. Neck, care, placement.",
'i5':"Five. Printing. Artwork, size, placement.",
'i6':"Six. Construction. Stitching, seams, trims.",
'miss':"Miss one, and your factory guesses.",
'no':"No tech pack yet? Send a sketch, or a photo. We build the spec with you.",
'cta':"D M us, tech pack. G H S Custom Gear.",
}
cfg=SynthesisConfig(length_scale=0.92)
for k,t in lines.items():
    with wave.open(f'{k}.wav','wb') as w: v.synthesize_wav(t,w,syn_config=cfg)
    with wave.open(f'{k}.wav') as w: print(k,round(w.getnframes()/w.getframerate(),2))
