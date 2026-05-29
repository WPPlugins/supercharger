import { createContext, useContext, useState, useCallback, ReactNode, useRef, MutableRefObject } from 'react';

interface ProcessState {
  isRunning: boolean;
  progress: { processed: number; total: number };
  currentPost: string;
  type?: 'full' | 'incremental';
  moduleSlug?: string;
}

interface ProcessContextType {
  // Process state management
  indexingState: ProcessState;
  generationState: ProcessState;
  setIndexingState: (state: Partial<ProcessState>) => void;
  setGenerationState: (state: Partial<ProcessState>) => void;

  // Stop requested refs (shared across component mounts)
  indexingStopRef: MutableRefObject<boolean>;
  generationStopRef: MutableRefObject<boolean>;

  hasActiveProcess: () => boolean;
  stopAllProcesses: () => void;
  registerStopCallback: (type: 'indexing' | 'generation', callback: () => void) => void;
  unregisterStopCallback: (type: 'indexing' | 'generation') => void;
}

const ProcessContext = createContext<ProcessContextType | undefined>(undefined);

const defaultProcessState: ProcessState = {
  isRunning: false,
  progress: { processed: 0, total: 0 },
  currentPost: '',
  type: undefined,
};

export function ProcessProvider({ children }: { children: ReactNode }) {
  const [indexingState, setIndexingStateRaw] = useState<ProcessState>(defaultProcessState);
  const [generationState, setGenerationStateRaw] = useState<ProcessState>(defaultProcessState);

  // Shared stop refs that persist across component unmounts
  const indexingStopRef = useRef(false);
  const generationStopRef = useRef(false);

  const stopCallbacks = useRef<{
    indexing?: () => void;
    generation?: () => void;
  }>({});

  const setIndexingState = useCallback((state: Partial<ProcessState>) => {
    setIndexingStateRaw(prev => ({ ...prev, ...state }));
  }, []);

  const setGenerationState = useCallback((state: Partial<ProcessState>) => {
    setGenerationStateRaw(prev => ({ ...prev, ...state }));
  }, []);

  const hasActiveProcess = useCallback(() => {
    return indexingState.isRunning || generationState.isRunning;
  }, [indexingState.isRunning, generationState.isRunning]);

  const registerStopCallback = useCallback((type: 'indexing' | 'generation', callback: () => void) => {
    stopCallbacks.current[type] = callback;
  }, []);

  const unregisterStopCallback = useCallback((type: 'indexing' | 'generation') => {
    delete stopCallbacks.current[type];
  }, []);

  const stopAllProcesses = useCallback(() => {
    // Set stop flags
    indexingStopRef.current = true;
    generationStopRef.current = true;

    // Call all registered stop callbacks
    if (stopCallbacks.current.indexing) {
      stopCallbacks.current.indexing();
    }
    if (stopCallbacks.current.generation) {
      stopCallbacks.current.generation();
    }
  }, []);

  return (
    <ProcessContext.Provider
      value={{
        indexingState,
        generationState,
        setIndexingState,
        setGenerationState,
        indexingStopRef,
        generationStopRef,
        hasActiveProcess,
        stopAllProcesses,
        registerStopCallback,
        unregisterStopCallback,
      }}
    >
      {children}
    </ProcessContext.Provider>
  );
}

export function useProcess() {
  const context = useContext(ProcessContext);
  if (!context) {
    throw new Error('useProcess must be used within ProcessProvider');
  }
  return context;
}
