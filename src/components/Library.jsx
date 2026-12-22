import builtInExercises from '../data/exercises.json';
import ExerciseAnimation from './ExerciseAnimation';

const sorted = [...builtInExercises].sort((a, b) => a.name.localeCompare(b.name));

function LibraryCard({ exercise, isGenerated = false }) {
  return (
    <div className={`library-card${isGenerated ? ' library-card-generated' : ''}`}>
      <div className="library-card-illustration">
        <ExerciseAnimation exerciseId={exercise.id} />
      </div>
      <div className="library-card-info">
        <h3>{exercise.name}</h3>
        <span className={`library-tag${isGenerated ? ' library-tag-new' : ''}`}>
          {isGenerated ? '✨ ' : ''}{exercise.category}
        </span>
        <p>{exercise.description}</p>
        {exercise.muscles?.length > 0 && (
          <p className="library-muscles">
            {Array.isArray(exercise.muscles)
              ? exercise.muscles.join(', ')
              : exercise.muscles}
          </p>
        )}
      </div>
    </div>
  );
}

export default function Library({ onBack, customExercises = [] }) {
  const totalCount = sorted.length + customExercises.length;

  return (
    <div className="library">
      <div className="library-header">
        <button className="btn btn-secondary btn-small" onClick={onBack}>
          ← Back
        </button>
        <h1>Exercise Library</h1>
        <p>{totalCount} exercises</p>
      </div>

      <div className="library-list">
        {sorted.map((exercise) => (
          <LibraryCard key={exercise.id} exercise={exercise} />
        ))}
      </div>

      {customExercises.length > 0 && (
        <>
          <div className="library-section-header">
            <h2>✨ Generated Exercises</h2>
            <p>{customExercises.length} AI-invented</p>
          </div>
          <div className="library-list">
            {customExercises.map((exercise) => (
              <LibraryCard key={exercise.id} exercise={exercise} isGenerated />
            ))}
          </div>
        </>
      )}
    </div>
  );
}
