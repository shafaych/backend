import numpy as np,wave
SR=22050
def rd(n):
    with wave.open(n+'.wav') as w:
        sr=w.getframerate();a=np.frombuffer(w.readframes(w.getnframes()),np.int16).astype(float)/32768
    if sr!=SR:
        a=np.interp(np.arange(0,len(a),sr/SR),np.arange(len(a)),a)
    return a
T=42;out=np.zeros(int(T*SR)+SR)
def put(a,t,g=1):
    i=int(t*SR);out[i:i+len(a)]+=a[:len(out)-i]*g
rng=np.random.default_rng(1)
def env(n,a=.01,d=.3):
    x=np.arange(n)/SR;return np.minimum(x/a,1)*np.exp(-x/d)
def whoosh(dur=.5,up=True):
    n=int(dur*SR);x=rng.standard_normal(n);t=np.arange(n)/n
    f=(.02+.35*t**2) if up else (.37-.35*t)
    y=np.zeros(n);lp=0
    for i in range(n):
        lp+=f[i]*(x[i]-lp);y[i]=lp
    y=y-np.convolve(y,np.ones(200)/200,'same')*0  # bandpassish
    e=np.sin(np.pi*t)**1.5
    return y*e*3
def click(f=1800):
    n=int(.12*SR);t=np.arange(n)/SR
    return (np.sin(2*np.pi*f*t)*np.exp(-t*60)+.5*np.sin(2*np.pi*f*2*t)*np.exp(-t*90))*.6
def pop(f0=300,f1=80,d=.35):
    n=int(d*SR);t=np.arange(n)/SR;f=f1+(f0-f1)*np.exp(-t*25)
    ph=2*np.pi*np.cumsum(f)/SR;return np.sin(ph)*np.exp(-t*9)
def boom():
    n=int(1.4*SR);t=np.arange(n)/SR
    b=np.sin(2*np.pi*(45+90*np.exp(-t*8))*t)*np.exp(-t*3)
    nz=rng.standard_normal(n)*np.exp(-t*12)*.3
    return (b+nz)
def riser(d=1.2):
    n=int(d*SR);t=np.arange(n)/SR;f=200+1800*(t/d)**2
    return np.sin(2*np.pi*np.cumsum(f)/SR)*(t/d)**2*.25
def ding(f=1320):
    n=int(1.6*SR);t=np.arange(n)/SR
    return (np.sin(2*np.pi*f*t)+.4*np.sin(2*np.pi*f*2.01*t)+.2*np.sin(2*np.pi*f*3*t))*np.exp(-t*3)*.3
# SFX
put(whoosh(.6),0.0,.5)
put(boom()[:int(.5*SR)],0.0,.25)
for i in range(6):
    s=4+i*3.9
    put(whoosh(.35),s-.25,.45); put(click(1500+i*150),s+.1,.7); put(pop(260,70,.3),s+.05,.35)
    put(whoosh(.3,False),s+3.5,.3)
put(riser(.8),27.9,1); put(boom(),28.6,.9); put(click(900),29.6,.6)
put(whoosh(.5),31.4,.5); put(pop(400,90,.4),31.6,.4)
put(whoosh(.5),36.7,.5); put(boom()[:int(.9*SR)],37,.5); put(ding(),37.4,1); put(ding(1760),38.0,.6)
put(click(2200),32.9,.5)
# bed: soft pulse bass loop
bed=np.zeros_like(out);bpm=104;beat=60/bpm
for k in range(int(T/beat)):
    t=k*beat; a=pop(110,48,.35)*.35 if k%2==0 else pop(90,50,.2)*.15
    i=int(t*SR);bed[i:i+len(a)]+=a[:len(bed)-i]
    if k%1==0:
        n=int(.04*SR);hat=rng.standard_normal(n)*np.exp(-np.arange(n)/SR*150)*.05
        j=int((t+beat/2)*SR);bed[j:j+n]+=hat
out+=bed*.55
# VO
vo=np.zeros_like(out)
def v(n,t):
    a=rd(n);i=int(t*SR);vo[i:i+len(a)]+=a
v('intro',.5)
for i in range(6): v(f'i{i+1}',4.2+i*3.9)
v('miss',28.7);v('no',32.0);v('cta',38.0)
vo*=1.6
# duck bed/sfx slightly under vo
m=np.abs(vo);k=np.ones(int(.15*SR))/int(.15*SR);d=np.convolve(m,k,'same');duck=1-np.clip(d*4,0,.45)
mix=out*duck+vo
# simple reverb tail on VO
ir=np.exp(-np.arange(int(.35*SR))/SR*14)*rng.standard_normal(int(.35*SR))*.04
mix+=np.convolve(vo,ir)[:len(mix)]*.6
mix=np.tanh(mix*.9)*.85
mix=mix[:int(T*SR)]
with wave.open('mix.wav','wb') as w:
    w.setnchannels(1);w.setsampwidth(2);w.setframerate(SR);w.writeframes((mix*32767).astype(np.int16).tobytes())
print('ok',np.abs(mix).max())
